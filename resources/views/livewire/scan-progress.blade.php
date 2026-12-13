@php
    $badge = fn ($color) => [
        'info' => 'bg-navy-50 text-navy', 'success' => 'bg-teal-50 text-teal-800', 'warning' => 'bg-gold-50 text-gold-700',
        'danger' => 'bg-red-50 text-red-700', 'gray' => 'bg-gray-100 text-gray-600',
    ][$color];
    $breakdown = $scan->score_breakdown ?? [];
    $delta = fn (?int $d) => $d === null ? '' : ($d > 0 ? '+'.$d : (string) $d);
@endphp
<div @if ($scan->status->isActive()) wire:poll.2s @endif class="space-y-6">
    {{-- Status + progress --}}
    <div class="bg-white shadow-sm rounded-lg p-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <span class="rounded-full px-3 py-1 text-sm font-medium {{ $badge($scan->status->color()) }}">{{ $scan->status->label() }}</span>
                @if ($scan->status->isActive())
                    <span class="text-sm text-gray-500">{{ __('scans.running_help') }}</span>
                @endif
            </div>
            <span class="text-sm tabular-nums text-gray-500">{{ $scan->progress }}%</span>
        </div>
        <div class="mt-4 h-2 w-full rounded-full bg-gray-100" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $scan->progress }}">
            <div class="h-2 rounded-full bg-growth transition-all" style="width: {{ $scan->progress }}%"></div>
        </div>
        <ol class="mt-4 grid grid-cols-1 gap-2 sm:grid-cols-5">
            @foreach ($scan->steps as $step)
                <li wire:key="step-{{ $step->id }}" class="rounded-md border border-gray-100 p-3 text-sm">
                    <div class="font-medium text-gray-800">{{ $step->step->label() }}</div>
                    <div class="mt-1 text-xs {{ ['completed' => 'text-teal-700', 'failed' => 'text-red-600', 'skipped' => 'text-gray-500', 'running' => 'text-navy-600', 'pending' => 'text-gray-400'][$step->status->value] }}">
                        {{ $step->status->label() }}
                        @if ($step->reason && $step->status->value !== 'completed')
                            · {{ __('scans.reasons.'.$step->reason) }}
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    </div>

    @if ($scan->status->hasResults())
        @if ($breakdown['simulated'] ?? false)
            <p class="rounded-md bg-purple-50 p-3 text-sm text-purple-700">{{ __('scans.simulated_notice') }}</p>
        @endif

        {{-- Score --}}
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div class="bg-white shadow-sm rounded-lg p-6 text-center">
                <div class="text-sm text-gray-500">{{ __('scans.visibility_score') }}</div>
                @if ($scan->score !== null)
                    <div class="mt-2 text-5xl font-bold text-navy tabular-nums">{{ $scan->score }}</div>
                    <div class="text-xs text-gray-400">/ 100</div>
                    @if ($comparison && $comparison['score']['delta'] !== null)
                        <div class="mt-2 text-sm font-medium {{ $comparison['score']['delta'] >= 0 ? 'text-teal-700' : 'text-red-600' }}">
                            {{ __('scans.vs_previous', ['delta' => $delta($comparison['score']['delta'])]) }}
                        </div>
                    @endif
                    <div class="mt-2 text-xs text-gray-500">{{ __('scans.coverage', ['coverage' => $breakdown['coverage'] ?? 0]) }}</div>
                @else
                    <div class="mt-2 text-lg text-gray-500">{{ __('scans.no_score') }}</div>
                @endif
            </div>
            <div class="lg:col-span-2 grid grid-cols-1 gap-4 sm:grid-cols-2">
                @foreach ($breakdown['components'] ?? [] as $key => $component)
                    <div class="bg-white shadow-sm rounded-lg p-4">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-medium text-gray-700">{{ __('scans.components.'.$key) }}</span>
                            <span class="text-xs text-gray-400">{{ __('scans.weight', ['weight' => $component['weight']]) }}</span>
                        </div>
                        @if ($component['value'] !== null)
                            <div class="mt-1 flex items-baseline gap-2">
                                <span class="text-2xl font-semibold text-navy tabular-nums">{{ $component['value'] }}</span>
                                @if ($comparison && ($comparison['components'][$key]['delta'] ?? null) !== null)
                                    <span class="text-xs {{ $comparison['components'][$key]['delta'] >= 0 ? 'text-teal-700' : 'text-red-600' }}">{{ $delta($comparison['components'][$key]['delta']) }}</span>
                                @endif
                            </div>
                            <div class="mt-2 h-1.5 rounded-full bg-gray-100"><div class="h-1.5 rounded-full bg-navy" style="width: {{ $component['value'] }}%"></div></div>
                        @else
                            <div class="mt-1 text-sm text-gray-500">{{ __('scans.missing') }} · {{ __('scans.reasons.'.($component['factors']['reason'] ?? 'not_checked')) }}</div>
                        @endif
                        <details class="mt-2 text-xs text-gray-600">
                            <summary class="cursor-pointer text-navy-600">{{ __('scans.explain') }}</summary>
                            <ul class="mt-1 space-y-0.5">
                                @foreach ($component['factors'] as $factor => $value)
                                    @continue($factor === 'reason')
                                    <li class="flex justify-between gap-2">
                                        <span>{{ __('scans.factors.'.$factor) }}</span>
                                        <span class="tabular-nums">{{ is_bool($value) ? ($value ? '✓' : '✗') : ($value ?? __('common.not_available')) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </details>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Keywords --}}
        <div class="bg-white shadow-sm rounded-lg p-6">
            <h3 class="font-semibold text-navy mb-4">{{ __('scans.keywords.title') }}</h3>
            @if ($scan->keywordResults->isEmpty())
                <p class="text-sm text-gray-500">{{ __('scans.keywords.none') }}</p>
            @else
                @php $previousByKeyword = collect($comparison['keywords'] ?? [])->keyBy('keyword'); @endphp
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="text-gray-500">
                            <tr>
                                <th class="py-2 pe-4 text-start font-medium">{{ __('scans.keywords.keyword') }}</th>
                                <th class="py-2 pe-4 text-start font-medium">{{ __('scans.keywords.position') }}</th>
                                <th class="py-2 pe-4 text-start font-medium">{{ __('scans.keywords.previous') }}</th>
                                <th class="py-2 text-start font-medium">{{ __('scans.keywords.change') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($scan->keywordResults->sortBy(fn ($r) => $r->position ?? PHP_INT_MAX) as $result)
                                @php $cmp = $previousByKeyword->get($result->keyword); @endphp
                                <tr wire:key="kr-{{ $result->id }}">
                                    <td class="py-2 pe-4">{{ $result->keyword }}</td>
                                    <td class="py-2 pe-4 tabular-nums">
                                        @if ($result->position !== null)
                                            <span class="font-semibold {{ $result->position <= 3 ? 'text-teal-700' : ($result->position <= 10 ? 'text-navy' : 'text-gold-700') }}">#{{ $result->position }}</span>
                                        @else
                                            <span class="text-gray-400">{{ __('scans.keywords.not_found', ['depth' => $result->checked_depth]) }}</span>
                                        @endif
                                    </td>
                                    <td class="py-2 pe-4 tabular-nums text-gray-500">{{ $cmp && $cmp['previous'] !== null ? '#'.$cmp['previous'] : '—' }}</td>
                                    <td class="py-2 text-xs">{{ $cmp ? __('scans.changes.'.$cmp['change']) : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-3"><x-provenance :value="$scan->keywordResults->first()->provenance" /></div>
            @endif
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            {{-- Website --}}
            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="font-semibold text-navy mb-4">{{ __('scans.website.title') }}</h3>
                @if ($scan->websiteAudit)
                    <dl class="grid grid-cols-2 gap-4">
                        @foreach ($scan->websiteAudit->categoryScores() as $category => $value)
                            <div>
                                <dt class="text-xs text-gray-500">{{ __('scans.factors.'.$category) }}</dt>
                                <dd class="text-xl font-semibold tabular-nums {{ $value === null ? 'text-gray-400' : ($value >= 90 ? 'text-teal-700' : ($value >= 50 ? 'text-gold-700' : 'text-red-600')) }}">{{ $value ?? __('common.not_available') }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    <div class="mt-3 flex items-center gap-2 text-xs text-gray-500">
                        <x-provenance :value="$scan->websiteAudit->provenance" />
                        <span>{{ __('scans.website.strategy.'.$scan->websiteAudit->strategy) }}</span>
                    </div>
                @else
                    <p class="text-sm text-gray-500">{{ __('scans.website.none') }}</p>
                @endif
            </div>

            {{-- Listing --}}
            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="font-semibold text-navy mb-4">{{ __('scans.listing.title') }}</h3>
                @if ($listing && $listing->status->value === 'completed' && ($listing->summary['found'] ?? false))
                    <dl class="grid grid-cols-2 gap-4 text-sm">
                        <div><dt class="text-xs text-gray-500">{{ __('scans.factors.rating') }}</dt><dd class="text-xl font-semibold">{{ $listing->summary['rating'] !== null ? number_format($listing->summary['rating'], 1).' ★' : __('common.not_available') }}</dd></div>
                        <div><dt class="text-xs text-gray-500">{{ __('scans.factors.review_count') }}</dt><dd class="text-xl font-semibold">{{ $listing->summary['review_count'] ?? __('common.not_available') }}</dd></div>
                    </dl>
                    <div class="mt-3"><x-provenance :value="$listing->summary['provenance'] ?? null" /></div>
                @else
                    <p class="text-sm text-gray-500">{{ __('scans.reasons.'.($listing?->reason ?? 'no_listing')) }}</p>
                @endif
            </div>
        </div>

        {{-- Competitor suggestions --}}
        @if ($suggestions->isNotEmpty())
            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="font-semibold text-navy mb-1">{{ __('scans.competitors.title') }}</h3>
                <p class="text-sm text-gray-500 mb-4">{{ __('scans.competitors.help') }}</p>
                <ul class="divide-y divide-gray-100">
                    @foreach ($suggestions as $competitor)
                        <li wire:key="comp-{{ $competitor->id }}" class="flex flex-wrap items-center justify-between gap-3 py-3">
                            <div class="min-w-0">
                                <div class="font-medium text-gray-900">{{ $competitor->name }}</div>
                                <div class="text-xs text-gray-500">
                                    @php $reasons = $competitor->discovery_reasons ?? []; @endphp
                                    @if (($reasons['source'] ?? null) === 'search')
                                        {{ __('scans.competitors.reason_search', ['count' => $reasons['appearances'], 'total' => $reasons['keywords_checked'], 'best' => $reasons['best_position']]) }}
                                    @else
                                        {{ __('scans.competitors.reason_listing', ['category' => $reasons['category'] ?? '', 'city' => $reasons['city'] ?? '']) }}
                                        @if ($competitor->rating !== null) · {{ number_format($competitor->rating, 1) }} ★ ({{ $competitor->review_count ?? 0 }}) @endif
                                    @endif
                                </div>
                            </div>
                            @if ($canEdit)
                                <div class="flex gap-2">
                                    <form method="POST" action="{{ route('businesses.competitors.accept', [$business, $competitor]) }}">@csrf
                                        <button class="rounded-md bg-navy px-3 py-1.5 text-xs font-semibold text-white hover:bg-navy-600">{{ __('scans.competitors.track') }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('businesses.competitors.dismiss', [$business, $competitor]) }}">@csrf
                                        <button class="rounded-md border border-gray-300 px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50">{{ __('scans.competitors.dismiss') }}</button>
                                    </form>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    @endif
</div>
