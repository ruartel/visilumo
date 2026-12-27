<?php

namespace App\Modules\Geo\Jobs;

use App\Enums\AiTaskType;
use App\Models\Business;
use App\Models\GeoResponse;
use App\Models\GeoRun;
use App\Models\Organization;
use App\Models\User;
use App\Modules\Ai\AiManager;
use App\Modules\Ai\AiSettings;
use App\Modules\Ai\Data\AiTaskRequest;
use App\Modules\Ai\Exceptions\AiException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Asks one GEO question to one provider (one sample) through the official API (AiManager: guard,
 * budget, cost cap, usage). The question is sent as a plain user question with a neutral system prompt;
 * the business name is never added. Results are never reused between samples (repeated sampling).
 */
class ExecuteGeoQueryJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1; // provider retries happen inside ProviderHttpClient

    public int $timeout = 300;

    public function __construct(public readonly int $responseId) {}

    public function handle(AiManager $ai, AiSettings $settings, TenantContext $tenant): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }
        $response = GeoResponse::withoutGlobalScopes()->find($this->responseId);
        if (! $response || $response->status !== 'pending') {
            return;
        }
        $run = GeoRun::withoutGlobalScopes()->where('organization_id', $response->organization_id)->find($response->geo_run_id);
        if (! $run || $run->status === 'cancelled') {
            return;
        }
        $lock = Cache::lock('geo-response:'.$response->getKey(), 600);
        if (! $lock->get()) {
            return;
        }

        try {
            $tenant->runAs(Organization::query()->findOrFail($response->organization_id), function () use ($ai, $settings, $response, $run) {
                if ($run->status === 'pending') {
                    GeoRun::withoutGlobalScopes()->whereKey($run->getKey())->where('status', 'pending')->update(['status' => 'running', 'started_at' => now()]);
                }
                $business = Business::withoutGlobalScopes()->where('organization_id', $run->organization_id)->findOrFail($run->business_id);

                try {
                    $result = $ai->run(new AiTaskRequest(
                        task: AiTaskType::GeoVisibilityQuery,
                        business: $business,
                        user: $run->requested_by ? User::query()->find($run->requested_by) : null,
                        locale: $response->locale,
                        providerOverride: $response->provider,
                        modelOverride: $response->model,
                        webSearchOverride: $settings->geoWebSearch(),
                        plainQuestion: $response->query_text,
                        allowReuse: false,
                        sampleKey: 'geo:'.$response->getKey(),
                    ));
                } catch (AiException $e) {
                    $status = match ($e->errorCode) {
                        'budget_exceeded', 'kill_switch', 'cost_too_high' => 'blocked',
                        'provider_unavailable', 'route_disabled' => 'unavailable',
                        default => 'failed',
                    };
                    $response->forceFill(['status' => $status, 'error' => $e->detailedCode(), 'executed_at' => now()])->save();
                    GeoRun::withoutGlobalScopes()->whereKey($run->getKey())->increment('failed_requests');

                    return;
                }

                $days = (int) config('visilumo.ai.geo.response_text_days', 90);
                $execution = $result->execution;
                $response->forceFill([
                    'status' => 'completed',
                    'model' => $execution->model,
                    'response_text' => $days > 0 ? (string) ($result->output['text'] ?? '') : null,
                    'text_expires_at' => $days > 0 ? now()->addDays($days) : null,
                    'citations' => $result->citations,
                    'has_citations' => $result->citations !== [],
                    'web_grounded' => $result->webGrounded,
                    'input_tokens' => (int) $execution->input_tokens,
                    'output_tokens' => (int) $execution->output_tokens,
                    'cost_micros' => (int) $execution->cost_micros,
                    'ai_execution_id' => $execution->getKey(),
                    'executed_at' => now(),
                ])->save();
                GeoRun::withoutGlobalScopes()->whereKey($run->getKey())->increment('completed_requests');

                // Mentions are extracted from the text before it can expire.
                if ($days === 0) {
                    $response->setAttribute('response_text', (string) ($result->output['text'] ?? ''));
                }
                ExtractGeoMentionsJob::extract($response);
            });
        } catch (Throwable $e) {
            report($e);
            GeoResponse::withoutGlobalScopes()->whereKey($this->responseId)->where('status', 'pending')->update(['status' => 'failed', 'error' => 'internal_error', 'updated_at' => now()]);
        } finally {
            $lock->release();
        }
    }
}
