@php
    $badge = fn ($color) => [
        'info' => 'bg-navy-50 text-navy', 'success' => 'bg-teal-50 text-teal-800', 'warning' => 'bg-gold-50 text-gold-700',
        'danger' => 'bg-red-50 text-red-700', 'gray' => 'bg-gray-100 text-gray-600',
    ][$color] ?? 'bg-gray-100 text-gray-600';
    $stepColor = ['completed' => 'text-teal-700', 'failed' => 'text-red-600', 'skipped' => 'text-gray-500', 'running' => 'text-navy-600', 'pending' => 'text-gray-400'];
    $changeColor = ['improved' => 'text-teal-700', 'entered' => 'text-teal-700', 'declined' => 'text-red-600', 'dropped' => 'text-red-600'];
@endphp
<div @if ($scan->status->isActive()) wire:poll.3s @endif class="space-y-6">
    {{-- Status + real progress (share of steps finished) --}}
    <div class="bg-white shadow-sm rounded-lg p-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex flex-wrap items-center gap-3">
                <span class="rounded-full px-3 py-1 text-sm font-medium {{ $badge($scan->status->color()) }}">{{ $scan->status->label() }}</span>
                <span class="text-sm text-gray-500">{{ $scan->type->label() }}</span>
                @if ($scan->status->isActive())
                    @if ($scan->current_step)
                        <span class="text-sm text-navy-600">{{ __('scans.current_step', ['step' => __('scans.steps.'.$scan->current_step)]) }}</span>
                    @endif
                    <span class="text-sm text-gray-400">{{ __('scans.running_help') }}</span>
                @endif
            </div>
            <span class="text-sm tabular-nums text-gray-500">{{ $scan->progress }}%</span>
        </div>
        <div class="mt-4 h-2 w-full rounded-full bg-gray-100" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $scan->progress }}">
            <div class="h-2 rounded-full bg-growth transition-all" style="width: {{ $scan->progress }}%"></div>
        </div>
        <ol class="mt-4 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-5">
            @foreach ($scan->steps as $step)
                <li wire:key="step-{{ $step->id }}" class="rounded-md border border-gray-100 p-3 text-sm">
                    <div class="font-medium text-gray-800">{{ $step->step->label() }}</div>
                    <div class="mt-1 text-xs {{ $stepColor[$step->status->value] ?? 'text-gray-400' }}">
                        {{ $step->status->label() }}
                        @if ($step->reason && $step->status->value !== 'completed')
                            · {{ __('scans.reasons.'.$step->reason) }}
                        @endif
                    </div>
                    @if ($step->is_optional && $step->status->value !== 'completed')
                        <div class="mt-0.5 text-[11px] text-gray-400">{{ __('scans.optional_step') }}</div>
                    @endif
                </li>
            @endforeach
        </ol>
        @if ($scan->status->value === 'partially_completed')
            <p class="mt-4 text-sm text-gold-700">{{ __('scans.partial_help') }}</p>
        @elseif ($scan->status->value === 'failed')
            <p class="mt-4 text-sm text-red-600">{{ __('scans.failed_help') }}</p>
        @endif
    </div>

    @if ($scan->status->hasResults())
        @include('businesses._score', ['score' => $score, 'comparison' => $scoreComparison])

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <div class="bg-white shadow-sm rounded-lg p-6">
                <div class="flex items-center justify-between mb-2">
                    <h3 class="font-semibold text-navy">{{ __('businesses.top_findings') }}</h3>
                    <a href="{{ route('businesses.show', $business) }}#findings" class="text-sm text-navy-600 hover:underline">{{ __('businesses.all_findings') }}</a>
                </div>
                @include('businesses._findings', ['findings' => $findings, 'business' => $business])
            </div>

            <div class="bg-white shadow-sm rounded-lg p-6">
                <div class="flex items-center justify-between mb-2">
                    <h3 class="font-semibold text-navy">{{ __('scans.keyword_changes') }}</h3>
                    <a href="{{ route('businesses.search', $business) }}" class="text-sm text-navy-600 hover:underline">{{ __('scans.see_details') }}</a>
                </div>
                @if ($keywordChanges === [])
                    <p class="text-sm text-gray-500">{{ __('scans.no_keyword_changes') }}</p>
                @else
                    <table class="min-w-full text-sm">
                        <thead class="text-gray-500">
                            <tr>
                                <th class="py-2 text-start font-medium">{{ __('search.keyword') }}</th>
                                <th class="py-2 text-start font-medium">{{ __('scans.previous') }}</th>
                                <th class="py-2 text-start font-medium">{{ __('scans.now') }}</th>
                                <th class="py-2 text-start font-medium"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($keywordChanges as $row)
                                <tr>
                                    <td class="py-2">{{ $row['keyword'] }} <span class="text-xs text-gray-400">{{ __('search.devices.'.$row['device']) }}</span></td>
                                    <td class="py-2 tabular-nums">{{ $row['previous'] ?? '—' }}</td>
                                    <td class="py-2 tabular-nums">{{ $row['current'] ?? '—' }}</td>
                                    <td class="py-2 text-xs {{ $changeColor[$row['change']] ?? 'text-gray-500' }}">{{ __('scans.change.'.$row['change']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>

        @if ($suggestions->isNotEmpty())
            <div class="bg-white shadow-sm rounded-lg p-6">
                <div class="flex items-center justify-between mb-1">
                    <h3 class="font-semibold text-navy">{{ __('scans.competitors.title') }}</h3>
                    <a href="{{ route('businesses.competitors.index', $business) }}" class="text-sm text-navy-600 hover:underline">{{ __('scans.see_details') }}</a>
                </div>
                <p class="text-sm text-gray-500 mb-3">{{ __('scans.competitors.help') }}</p>
                <ul class="divide-y divide-gray-100">
                    @foreach ($suggestions as $competitor)
                        <li wire:key="comp-{{ $competitor->id }}" class="flex flex-wrap items-center justify-between gap-3 py-2">
                            <span class="font-medium text-gray-900">{{ $competitor->name }}</span>
                            @if ($competitor->relevance_score !== null)
                                <span class="text-xs text-gray-500">{{ __('competitors.relevance', ['score' => $competitor->relevance_score]) }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    @endif
</div>
