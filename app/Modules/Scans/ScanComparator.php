<?php

namespace App\Modules\Scans;

use App\Models\BusinessScore;
use App\Models\Scan;
use App\Modules\Scoring\ScoreComparator;

/**
 * Compares a scan with the previous finished scan of the same business. Score deltas only when the scores
 * are comparable (ScoreComparator); keyword positions only for the same keyword, language and device.
 */
class ScanComparator
{
    public function __construct(private readonly ScoreComparator $scores) {}

    /** @return array<string, mixed>|null null when there is nothing to compare with */
    public function compare(Scan $current): ?array
    {
        $previous = $current->previous_scan_id ? Scan::query()->find($current->previous_scan_id) : null;
        if (! $previous) {
            return null;
        }

        $currentScore = BusinessScore::query()->with('breakdowns')->where('scan_id', $current->getKey())->first();
        $previousScore = BusinessScore::query()->with('breakdowns')->where('scan_id', $previous->getKey())->first();

        return [
            'previous_scan_id' => $previous->getKey(),
            'previous_date' => $previous->created_at,
            'score' => $currentScore ? $this->scores->compare($currentScore, $previousScore) : null,
            'keywords' => $this->keywords($previous, $current),
        ];
    }

    /**
     * Lower position is better. change: improved | declined | unchanged | entered | dropped | new | not_found.
     *
     * @return list<array<string, mixed>>
     */
    private function keywords(Scan $previous, Scan $current): array
    {
        $key = fn ($q) => $q->keyword.'|'.$q->language.'|'.$q->device;
        $before = $previous->searchQueries()->where('status', 'completed')->get()->keyBy($key);
        $out = [];
        foreach ($current->searchQueries()->where('status', 'completed')->orderBy('keyword')->get() as $query) {
            $old = $before->get($key($query));
            $now = $query->organic_position;
            $was = $old?->organic_position;
            $out[] = [
                'keyword' => $query->keyword,
                'device' => $query->device,
                'previous' => $was,
                'current' => $now,
                'change' => match (true) {
                    $old === null => 'new',
                    $was === null && $now === null => 'not_found',
                    $was === null => 'entered',
                    $now === null => 'dropped',
                    $now < $was => 'improved',
                    $now > $was => 'declined',
                    default => 'unchanged',
                },
            ];
        }

        return $out;
    }
}
