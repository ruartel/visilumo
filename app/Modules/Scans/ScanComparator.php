<?php

namespace App\Modules\Scans;

use App\Models\Scan;

/**
 * Compares a scan with the previous finished scan of the same business.
 * Only values present in both scans produce a delta; anything else is reported as new/lost/missing.
 */
class ScanComparator
{
    /** @return array<string, mixed>|null null when there is nothing to compare with */
    public function compare(Scan $current): ?array
    {
        $previous = $current->previous_scan_id
            ? Scan::query()->with(['keywordResults', 'websiteAudit'])->find($current->previous_scan_id)
            : null;

        if (! $previous) {
            return null;
        }

        $current->loadMissing(['keywordResults', 'websiteAudit']);

        return [
            'previous_scan_id' => $previous->getKey(),
            'previous_date' => $previous->created_at,
            'score' => $this->delta($previous->score, $current->score),
            'components' => $this->components($previous, $current),
            'keywords' => $this->keywords($previous, $current),
            'website' => $this->website($previous, $current),
        ];
    }

    /** @return array{previous: int|null, current: int|null, delta: int|null} */
    private function delta(?int $previous, ?int $current): array
    {
        return [
            'previous' => $previous,
            'current' => $current,
            'delta' => $previous !== null && $current !== null ? $current - $previous : null,
        ];
    }

    /** @return array<string, array{previous: int|null, current: int|null, delta: int|null}> */
    private function components(Scan $previous, Scan $current): array
    {
        $out = [];
        $before = $previous->score_breakdown['components'] ?? [];
        $after = $current->score_breakdown['components'] ?? [];
        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $key) {
            $out[$key] = $this->delta($before[$key]['value'] ?? null, $after[$key]['value'] ?? null);
        }

        return $out;
    }

    /**
     * Lower position is better. change: improved | declined | unchanged | entered | dropped | new | not_found.
     *
     * @return list<array<string, mixed>>
     */
    private function keywords(Scan $previous, Scan $current): array
    {
        $before = $previous->keywordResults->keyBy('keyword');
        $rows = [];

        foreach ($current->keywordResults->sortBy('keyword') as $result) {
            $old = $before->get($result->keyword);
            $was = $old?->position;
            $now = $result->position;

            $change = match (true) {
                $old === null => 'new',
                $was === null && $now === null => 'not_found',
                $was === null => 'entered',
                $now === null => 'dropped',
                $now < $was => 'improved',
                $now > $was => 'declined',
                default => 'unchanged',
            };

            $rows[] = [
                'keyword' => $result->keyword,
                'previous' => $was,
                'current' => $now,
                // Positive = moved up.
                'movement' => $was !== null && $now !== null ? $was - $now : null,
                'change' => $change,
            ];
        }

        return $rows;
    }

    /** @return array<string, array{previous: int|null, current: int|null, delta: int|null}> */
    private function website(Scan $previous, Scan $current): array
    {
        $before = $previous->websiteAudit?->categoryScores() ?? [];
        $after = $current->websiteAudit?->categoryScores() ?? [];
        $out = [];
        foreach (['performance', 'seo', 'accessibility', 'best_practices'] as $key) {
            $out[$key] = $this->delta($before[$key] ?? null, $after[$key] ?? null);
        }

        return $out;
    }
}
