<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 class="font-semibold text-xl text-navy leading-tight">{{ __('scans.history_of', ['name' => $business->name]) }}</h2>
            <a href="{{ route('businesses.show', $business) }}" class="text-sm text-navy-600 hover:underline">{{ __('scans.back_to_business') }}</a>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 px-4 space-y-6">
        @if ($history->count() >= 2)
            @php
                $w = 600; $h = 160; $pad = 10;
                $n = $history->count();
                $points = $history->values()->map(fn ($s, $i) => round($pad + ($w - 2 * $pad) * $i / max(1, $n - 1), 1).','.round($h - $pad - ($h - 2 * $pad) * $s->score / 100, 1))->implode(' ');
            @endphp
            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="font-semibold text-navy mb-4">{{ __('scans.score_trend') }}</h3>
                <svg viewBox="0 0 {{ $w }} {{ $h }}" class="w-full h-40" role="img" aria-label="{{ __('scans.score_trend') }}" dir="ltr">
                    <line x1="{{ $pad }}" y1="{{ $h / 2 }}" x2="{{ $w - $pad }}" y2="{{ $h / 2 }}" stroke="#E5E7EB" stroke-dasharray="4"/>
                    <polyline points="{{ $points }}" fill="none" stroke="#14243B" stroke-width="3" stroke-linejoin="round"/>
                    @foreach ($history->values() as $i => $s)
                        <circle cx="{{ round($pad + ($w - 2 * $pad) * $i / max(1, $n - 1), 1) }}" cy="{{ round($h - $pad - ($h - 2 * $pad) * $s->score / 100, 1) }}" r="4" fill="#E9A326"><title>{{ $s->created_at->toDateString() }}: {{ $s->score }}</title></circle>
                    @endforeach
                </svg>
            </div>
        @endif

        <div class="bg-white shadow-sm rounded-lg overflow-hidden">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-gray-500">
                    <tr>
                        <th class="px-6 py-3 text-start font-medium">{{ __('scans.date') }}</th>
                        <th class="px-6 py-3 text-start font-medium">{{ __('scans.type') }}</th>
                        <th class="px-6 py-3 text-start font-medium">{{ __('scans.status_label') }}</th>
                        <th class="px-6 py-3 text-start font-medium">{{ __('scans.visibility_score') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($scans as $scan)
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-3"><a href="{{ route('businesses.scans.show', [$business, $scan]) }}" class="text-navy-700 hover:underline">{{ $scan->created_at->translatedFormat('j M Y, H:i') }}</a></td>
                            <td class="px-6 py-3">{{ __('scans.types.'.$scan->type->value) }}</td>
                            <td class="px-6 py-3">{{ $scan->status->label() }}</td>
                            <td class="px-6 py-3 tabular-nums">{{ $scan->score ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-6 py-10 text-center text-gray-500">{{ __('scans.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div>{{ $scans->links() }}</div>
    </div>
</x-app-layout>
