<x-app-layout>
    @include('businesses._header', ['title' => __('ai.recommendations.title'), 'scan' => null])
    @include('businesses._nav', ['active' => 'recommendations'])

    @php
        $priorityClass = fn ($p) => match ($p->value) {
            'critical' => 'bg-red-100 text-red-800', 'high' => 'bg-gold-100 text-gold-700',
            'medium' => 'bg-navy-50 text-navy', default => 'bg-gray-100 text-gray-600',
        };
    @endphp
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 px-4 space-y-6">
        <p class="text-sm text-gray-600">{{ __('ai.recommendations.intro') }}</p>
        @if ($recommendations->isEmpty())
            <div class="bg-white shadow-sm rounded-lg p-6 text-sm text-gray-500">{{ __('ai.recommendations.empty') }}</div>
        @endif
        @foreach ($recommendations as $rec)
            <div class="bg-white shadow-sm rounded-lg p-6" x-data="{ open: {{ $loop->first ? 'true' : 'false' }} }">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded px-2 py-0.5 text-xs font-semibold {{ $priorityClass($rec->priority) }}">{{ $rec->priority->label() }}</span>
                            <span class="text-xs text-gray-500">{{ $rec->category->label() }}</span>
                            @if ($rec->status->value === 'recurring')<span class="text-xs text-gold-700">{{ __('ai.recommendations.recurring', ['count' => $rec->times_seen]) }}</span>@endif
                            <x-provenance :value="$rec->source === 'ai' ? 'recommendation' : 'verified'" />
                        </div>
                        <button type="button" class="mt-1 text-start font-semibold text-gray-900 hover:underline" @click="open = !open">{{ $rec->title }}</button>
                        <div class="text-xs text-gray-500">{{ __('ai.impact', ['level' => $rec->impact->label()]) }} · {{ __('ai.effort', ['level' => $rec->effort->label()]) }} · {{ __('ai.confidence', ['level' => $rec->confidence->label()]) }}@if ($rec->cost_range) · {{ __('ai.cost_range.'.$rec->cost_range) }}@endif</div>
                    </div>
                    @can('update', $business)
                        <form method="POST" action="{{ route('businesses.recommendations.update', [$business, $rec]) }}" class="flex items-center gap-2">
                            @csrf @method('PUT')
                            <select name="status" class="rounded-md border-gray-300 text-xs" aria-label="{{ __('ai.recommendations.status') }}">
                                <option value="dismissed">{{ __('ai.enums.recommendation_status.dismissed') }}</option>
                                <option value="not_applicable">{{ __('ai.enums.recommendation_status.not_applicable') }}</option>
                                <option value="resolved">{{ __('ai.recommendations.mark_done') }}</option>
                            </select>
                            <x-secondary-button type="submit" class="!text-xs">{{ __('ai.save') }}</x-secondary-button>
                        </form>
                    @endcan
                </div>
                <div x-show="open" x-cloak class="mt-4 grid grid-cols-1 gap-4 text-sm md:grid-cols-2">
                    <div><div class="text-xs font-medium text-gray-500">{{ __('ai.recommendations.problem') }}</div><x-ai.text :text="$rec->problem" /></div>
                    <div><div class="text-xs font-medium text-gray-500">{{ __('ai.recommendations.why_label') }}</div><x-ai.text :text="(string) $rec->why_it_matters" /></div>
                    <div class="md:col-span-2"><div class="text-xs font-medium text-gray-500">{{ __('ai.recommendations.solution') }}</div><x-ai.text :text="$rec->solution" />
                        @if (! empty($rec->steps))<ol class="mt-2 list-decimal ps-5 text-gray-700">@foreach ($rec->steps as $step)<li>{{ $step }}</li>@endforeach</ol>@endif</div>
                    <div><div class="text-xs font-medium text-gray-500">{{ __('ai.recommendations.verify') }}</div>{{ $rec->verification_method ? __('ai.verification.'.$rec->verification_method) : '—' }}</div>
                    <div><div class="text-xs font-medium text-gray-500">{{ __('ai.recommendations.evidence') }}</div>
                        <ul class="text-xs text-gray-600">@foreach ($rec->evidence as $ev)<li>{{ $ev->label }}@if (! is_array($ev->value) && $ev->value !== null): <span class="tabular-nums">{{ \Illuminate\Support\Str::limit((string) $ev->value, 60) }}</span>@endif</li>@endforeach</ul></div>
                </div>
            </div>
        @endforeach
        @if ($hidden > 0)
            <div class="rounded-md bg-gold-50 p-4 text-sm text-gold-700">{{ trans_choice('ai.recommendations.hidden', $hidden, ['count' => $hidden]) }} <a href="{{ route('pricing') }}" class="font-semibold underline">{{ __('ai.upgrade') }}</a></div>
        @endif
        @if ($closed->isNotEmpty())
            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="font-semibold text-navy mb-2">{{ __('ai.recommendations.closed') }}</h3>
                <ul class="text-sm divide-y divide-gray-100">
                    @foreach ($closed as $rec)
                        <li class="flex flex-wrap justify-between gap-2 py-2"><span class="text-gray-700">{{ $rec->title }}</span>
                            <span class="flex items-center gap-2 text-xs text-gray-500">{{ $rec->status->label() }}
                                @can('update', $business)
                                    <form method="POST" action="{{ route('businesses.recommendations.update', [$business, $rec]) }}">@csrf @method('PUT')
                                        <input type="hidden" name="status" value="recurring"><button class="text-navy-600 hover:underline">{{ __('ai.recommendations.reopen') }}</button></form>
                                @endcan
                            </span></li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</x-app-layout>
