<x-app-layout>
    @include('businesses._header', ['title' => __('scans.history'), 'scan' => null])

    @include('businesses._nav', ['business' => $business, 'active' => 'history'])

    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 px-4 space-y-6">
        @if ($history->count() >= 2)
            @php
                // Points are connected only while the scoring version stays the same and the score is not
                // provisional (low coverage); otherwise a new segment starts, so the line never implies a
                // comparison that ScoreComparator would refuse.
                $w = 600; $h = 160; $pad = 10;
                $n = $history->count();
                $x = fn ($i) => round($pad + ($w - 2 * $pad) * $i / max(1, $n - 1), 1);
                $y = fn ($v) => round($h - $pad - ($h - 2 * $pad) * $v / 100, 1);
                $segments = []; $current = []; $prev = null;
                foreach ($history->values() as $i => $s) {
                    $breaks = $s->is_partial || ($prev && ($prev->version !== $s->version || $prev->is_partial));
                    if ($breaks && $current) { $segments[] = $current; $current = []; }
                    if (! $s->is_partial) { $current[] = $x($i).','.$y($s->overall); }
                    $prev = $s;
                }
                if ($current) { $segments[] = $current; }
            @endphp
            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="font-semibold text-navy mb-1">{{ __('scans.score_trend') }}</h3>
                <p class="text-xs text-gray-500 mb-4">{{ __('scans.trend_note') }}</p>
                <svg viewBox="0 0 {{ $w }} {{ $h }}" class="w-full h-40" role="img" aria-label="{{ __('scans.score_trend') }}" dir="ltr">
                    <line x1="{{ $pad }}" y1="{{ $h / 2 }}" x2="{{ $w - $pad }}" y2="{{ $h / 2 }}" stroke="#E5E7EB" stroke-dasharray="4"/>
                    @foreach ($segments as $segment)
                        @if (count($segment) > 1)
                            <polyline points="{{ implode(' ', $segment) }}" fill="none" stroke="#14243B" stroke-width="3" stroke-linejoin="round"/>
                        @endif
                    @endforeach
                    @foreach ($history->values() as $i => $s)
                        <circle cx="{{ $x($i) }}" cy="{{ $y($s->overall) }}" r="4" fill="{{ $s->is_partial ? '#9CA3AF' : '#E9A326' }}"><title>{{ $s->computed_at->toDateString() }}: {{ $s->overall }} ({{ $s->version }}, {{ $s->coverage }}%)</title></circle>
                    @endforeach
                </svg>
            </div>
        @endif

        <div class="bg-white shadow-sm rounded-lg overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-gray-500">
                    <tr>
                        <th class="px-6 py-3 text-start font-medium">{{ __('scans.date') }}</th>
                        <th class="px-6 py-3 text-start font-medium">{{ __('scans.type') }}</th>
                        <th class="px-6 py-3 text-start font-medium">{{ __('scans.status_label') }}</th>
                        <th class="px-6 py-3 text-start font-medium">{{ __('scans.score') }}</th>
                        <th class="px-6 py-3 text-start font-medium">{{ __('scans.coverage_label') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($scans as $scan)
                        @php $s = $scan->businessScore; @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-3"><a href="{{ route('businesses.scans.show', [$business, $scan]) }}" class="text-navy-700 hover:underline">{{ $scan->created_at->translatedFormat('j M Y, H:i') }}</a></td>
                            <td class="px-6 py-3">{{ $scan->type->label() }}</td>
                            <td class="px-6 py-3">{{ $scan->status->label() }}</td>
                            <td class="px-6 py-3 tabular-nums {{ $s?->is_partial ? 'text-gray-400' : '' }}">
                                {{ $s?->overall ?? '—' }}
                                @if ($s?->is_partial)<span class="text-xs">({{ __('scoring.provisional_short') }})</span>@endif
                            </td>
                            <td class="px-6 py-3 tabular-nums">{{ $s ? $s->coverage.'%' : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-6 py-10 text-center text-gray-500">{{ __('scans.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div>{{ $scans->links() }}</div>
    </div>
</x-app-layout>
