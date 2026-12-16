<?php

namespace App\Modules\Geo\Jobs;

use App\Models\GeoResponse;
use App\Models\Organization;
use App\Modules\Geo\AiMentionDetectionService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** (Re)extracts mentions from a stored GEO answer, e.g. after a competitor was added or detection improved. */
class ExtractGeoMentionsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public function __construct(public readonly int $responseId) {}

    public function handle(TenantContext $tenant): void
    {
        $response = GeoResponse::withoutGlobalScopes()->find($this->responseId);
        if (! $response || $response->status !== 'completed' || $response->response_text === null) {
            return;
        }
        $tenant->runAs(Organization::query()->findOrFail($response->organization_id), fn () => self::extract($response));
    }

    public static function extract(GeoResponse $response): int
    {
        return app(AiMentionDetectionService::class)->detect($response);
    }
}
