<?php

namespace App\Modules\Intelligence\Listeners;

use App\Models\Business;
use App\Models\Organization;
use App\Modules\ActionPlans\TaskVerificationService;
use App\Modules\Ai\AiSettings;
use App\Modules\Intelligence\IntelligenceService;
use App\Modules\Recommendations\RecommendationService;
use App\Modules\Scans\Events\ScanFinished;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * After a scan: refresh rule recommendations (free), verify tasks against the new evidence, and, only when
 * explicitly enabled by the super admin (ai.features.auto_after_scan), request an AI report. Failures here
 * never affect the scan itself.
 */
class HandleScanFinished
{
    public function __construct(
        private readonly RecommendationService $recommendations,
        private readonly TaskVerificationService $verifier,
        private readonly IntelligenceService $intelligence,
        private readonly AiSettings $settings,
        private readonly TenantContext $tenant,
    ) {}

    public function handle(ScanFinished $event): void
    {
        $scan = $event->scan;
        try {
            $organization = Organization::query()->findOrFail($scan->organization_id);
            $this->tenant->runAs($organization, function () use ($scan) {
                $business = Business::withoutGlobalScopes()->where('organization_id', $scan->organization_id)->find($scan->business_id);
                if (! $business) {
                    return;
                }
                $this->recommendations->syncFromScan($business, $scan);
                $this->verifier->verifyFromScan($business, $scan);

                if ($this->settings->featureEnabled('auto_after_scan')) {
                    try {
                        $this->intelligence->request($business, null);
                    } catch (Throwable $e) {
                        Log::info('Automatic intelligence report not created', ['scan' => $scan->getKey(), 'reason' => $e::class]);
                    }
                }
            });
        } catch (Throwable $e) {
            Log::warning('Post-scan intelligence hook failed', ['scan' => $scan->getKey(), 'exception' => $e::class]);
            report($e);
        }
    }
}
