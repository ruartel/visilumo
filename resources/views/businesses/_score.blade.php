{{-- Visilumo Score card. Expects $score (BusinessScore|null) and $comparison (array|null). --}}
@php $delta = fn (?int $d) => $d === null ? '' : ($d > 0 ? '+'.$d : (string) $d); @endphp
<div class="bg-white shadow-sm rounded-lg p-6">
    <div class="flex flex-wrap items-start justify-between gap-6">
        <div>
            <h3 class="font-semibold text-navy mb-1">{{ __('scoring.title') }}</h3>
            @if ($score && $score->overall !== null)
                <div class="flex items-baseline gap-2">
                    <span class="text-5xl font-bold tabular-nums {{ $score->is_partial ? 'text-gray-400' : 'text-navy' }}">{{ $score->overall }}</span>
                    <span class="text-sm text-gray-400">/ 100</span>
                    @if ($comparison && $comparison['comparable'] && $comparison['delta'] !== 0)
                        <span class="text-sm font-medium {{ $comparison['delta'] > 0 ? 'text-teal-700' : 'text-red-600' }}">{{ __('scoring.delta', ['delta' => $delta($comparison['delta'])]) }}</span>
                    @endif
                </div>
                @if ($score->is_partial)
                    <p class="mt-1 inline-block rounded bg-gold-50 px-2 py-0.5 text-xs font-medium text-gold-700">{{ __('scoring.provisional') }}</p>
                @endif
                <p class="mt-1 text-xs text-gray-500">{{ __('scoring.coverage', ['coverage' => $score->coverage]) }}</p>
                @if ($comparison && ! $comparison['comparable'] && $comparison['reason'] !== 'no_previous')
                    <p class="text-xs text-gray-400">{{ __('scoring.not_comparable.'.$comparison['reason']) }}</p>
                @endif
                <p class="text-xs text-gray-400">{{ __('scoring.version', ['version' => $score->version, 'date' => $score->computed_at->translatedFormat('j M Y, H:i')]) }}</p>
            @else
                <p class="text-sm text-gray-500">{{ __('scoring.no_score') }}</p>
            @endif
        </div>
        @if ($score)
            <div class="grid flex-1 grid-cols-1 gap-3 sm:grid-cols-2 min-w-[16rem]">
                @foreach ($score->breakdowns->sortByDesc('weight') as $breakdown)
                    <div>
                        <div class="flex items-center justify-between text-sm">
                            <span class="text-gray-700">{{ $breakdown->category->label() }}</span>
                            <span class="tabular-nums {{ $breakdown->score === null ? 'text-gray-400' : 'text-navy font-semibold' }}">
                                {{ $breakdown->score ?? __('scoring.no_data') }}
                                @if ($comparison && ($comparison['categories'][$breakdown->category->value] ?? null))
                                    <span class="text-xs {{ $comparison['categories'][$breakdown->category->value] > 0 ? 'text-teal-700' : 'text-red-600' }}">{{ $delta($comparison['categories'][$breakdown->category->value]) }}</span>
                                @endif
                            </span>
                        </div>
                        <div class="mt-1 h-1.5 rounded-full bg-gray-100">
                            @if ($breakdown->score !== null)<div class="h-1.5 rounded-full bg-growth" style="width: {{ $breakdown->score }}%"></div>@endif
                        </div>
                        <div class="mt-0.5 text-[11px] text-gray-400">{{ __('scoring.weight', ['weight' => $breakdown->weight]) }} · {{ __('scans.coverage_label') }} {{ $breakdown->coverage }}%</div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
    <details class="mt-4 text-xs text-gray-600">
        <summary class="cursor-pointer text-navy-600">{{ __('scoring.explain') }}</summary>
        <p class="mt-1">{{ __('scoring.explain_text') }}</p>
    </details>
</div>
