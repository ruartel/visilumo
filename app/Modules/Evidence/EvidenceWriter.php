<?php

namespace App\Modules\Evidence;

use App\Enums\DataAvailability;
use App\Enums\DataProvenance;
use App\Models\Scan;
use App\Models\ScanResult;
use DateTimeInterface;

/**
 * Writes normalized evidence (scan_results). One row per scan, subject and metric (upsert, so steps can
 * be re-run). A metric without a value must carry an availability other than Available.
 */
class EvidenceWriter
{
    /**
     * @param  array{provider?: string|null, source_url?: string|null, evidence_ref?: string|null, confidence?: int|null, collected_at?: DateTimeInterface|null, expires_at?: DateTimeInterface|null, competitor_id?: int|null}  $meta
     */
    public function put(
        Scan $scan,
        string $category,
        string $metric,
        mixed $value,
        DataAvailability $availability,
        DataProvenance $provenance,
        array $meta = [],
    ): ScanResult {
        if ($availability === DataAvailability::Available && $value === null) {
            $availability = DataAvailability::Missing;
        }
        if (! $availability->hasValue()) {
            $value = null; // Unavailable is never stored as 0 or a placeholder.
        }

        $competitorId = $meta['competitor_id'] ?? null;
        $subject = $competitorId ? 'competitor:'.$competitorId : 'business';

        $result = ScanResult::query()->firstOrNew([
            'scan_id' => $scan->getKey(),
            'subject' => $subject,
            'metric' => $metric,
        ]);
        $result->organization_id = $scan->organization_id;
        $result->fill([
            'business_id' => $scan->business_id,
            'competitor_id' => $competitorId,
            'category' => $category,
            'value' => $value,
            'availability' => $availability,
            'provenance' => $provenance,
            'confidence' => $meta['confidence'] ?? null,
            'provider' => $meta['provider'] ?? null,
            'source_url' => isset($meta['source_url']) ? mb_substr((string) $meta['source_url'], 0, 2048) : null,
            'evidence_ref' => $meta['evidence_ref'] ?? null,
            'collected_at' => $meta['collected_at'] ?? now(),
            'expires_at' => $meta['expires_at'] ?? null,
        ])->save();

        return $result;
    }

    /** Expiry for provider content that may not be stored long-term (e.g. Google Places). */
    public static function placesExpiry(string $provider): ?DateTimeInterface
    {
        if ($provider !== 'google_places') {
            return null;
        }

        return now()->addDays((int) config('visilumo.retention.google_places_content_days', 30));
    }
}
