<?php

namespace App\Modules\Retention;

use App\Enums\DataAvailability;
use App\Models\AdvisorMessage;
use App\Models\AiExecution;
use App\Models\ApiUsageLog;
use App\Models\CompetitorSnapshot;
use App\Models\GeneratedContent;
use App\Models\GeoResponse;
use App\Models\ProviderRequest;
use App\Models\ScanResult;
use App\Models\SearchResult;
use App\Models\WebsiteAuditPage;
use Illuminate\Database\Eloquent\Builder;

/**
 * Enforces config('visilumo.retention') (see docs/DATA_RETENTION.md). System job: runs without a tenant,
 * so every query drops the tenant scope on purpose. Deletes in small chunks to keep locks short.
 */
class RetentionService
{
    private const CHUNK = 1000;

    /** @return array<string, int> what was cleared or deleted, by kind */
    public function prune(): array
    {
        $days = fn (string $key) => (int) config("visilumo.retention.{$key}");

        return [
            // Provider content whose terms limit storage (e.g. Google Places): keep the row, drop the value.
            'expired_evidence_values' => ScanResult::withoutGlobalScopes()
                ->whereNotNull('expires_at')->where('expires_at', '<=', now())
                ->where('availability', '!=', DataAvailability::Stale->value)
                ->update(['value' => null, 'availability' => DataAvailability::Stale->value, 'source_url' => null]),
            'expired_competitor_snapshots' => CompetitorSnapshot::withoutGlobalScopes()
                ->whereNotNull('provider_data_expires_at')->where('provider_data_expires_at', '<=', now())
                ->update(['rating' => null, 'review_count' => null, 'completeness' => null, 'provider_data_expires_at' => null]),

            'search_results' => $this->deleteOlderThan(SearchResult::withoutGlobalScopes(), $days('search_results_days')),
            'website_audit_pages' => $this->deleteOlderThan(WebsiteAuditPage::withoutGlobalScopes(), $days('website_audit_pages_days')),
            // Cached provider responses live on provider_requests, so this also bounds the response cache.
            'provider_requests' => $this->deleteOlderThan(
                ProviderRequest::query()->where('status', '!=', ProviderRequest::STATUS_RESERVED),
                $days('provider_requests_days'),
            ),
            'api_usage_logs' => $this->deleteOlderThan(ApiUsageLog::query(), $days('api_usage_logs_days')),
            'scan_results' => $this->deleteOlderThan(ScanResult::withoutGlobalScopes(), $days('scan_evidence_days')),

            // Phase 3: raw AI answers are kept only for a limited time; mentions, citations and scores stay.
            'geo_response_texts' => GeoResponse::withoutGlobalScopes()->whereNotNull('text_expires_at')->where('text_expires_at', '<=', now())
                ->whereNotNull('response_text')->update(['response_text' => null]),
            'ai_executions' => $this->deleteOlderThan(AiExecution::query(), $days('ai_executions_days')),
            'advisor_messages' => $this->deleteOlderThan(AdvisorMessage::withoutGlobalScopes(), $days('advisor_messages_days')),
            'generated_contents' => $this->deleteOlderThan(GeneratedContent::withoutGlobalScopes(), $days('generated_contents_days')),
        ];
    }

    private function deleteOlderThan(Builder $query, int $days): int
    {
        if ($days <= 0) {
            return 0; // 0 = keep (never "delete everything" by misconfiguration)
        }

        $cutoff = now()->subDays($days);
        $total = 0;
        do {
            $deleted = (clone $query)->where('created_at', '<', $cutoff)->limit(self::CHUNK)->delete();
            $total += $deleted;
        } while ($deleted === self::CHUNK);

        return $total;
    }
}
