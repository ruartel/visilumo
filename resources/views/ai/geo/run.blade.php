<x-app-layout>
    @include('businesses._header', ['title' => __('geo.run_title'), 'scan' => null])
    @include('businesses._nav', ['active' => 'geo'])

    @php $simulated = collect($run->providers)->contains(fn ($p) => ($p['provider'] ?? null) === 'fake'); @endphp
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 px-4 space-y-6">
        <x-ai.simulated :show="$simulated" />
        <div class="bg-white shadow-sm rounded-lg p-6 flex flex-wrap items-center justify-between gap-4">
            <div class="text-sm text-gray-600 space-y-1">
                <div class="font-semibold text-navy">{{ __('geo.run_status.'.$run->status) }}</div>
                <div>{{ __('geo.run_progress', ['done' => $run->completed_requests, 'failed' => $run->failed_requests, 'total' => $run->planned_requests]) }}</div>
                <div class="text-xs text-gray-400" dir="ltr">{{ collect($run->providers)->map(fn ($p) => $p['provider'].'/'.$p['model'])->implode(', ') }} · {{ __('geo.samples', ['count' => $run->samples_per_query]) }}</div>
            </div>
            @if (in_array($run->status, ['pending', 'running'], true))
                @can('useAi', $business)
                    <form method="POST" action="{{ route('businesses.geo.runs.cancel', [$business, $run]) }}">@csrf
                        <x-secondary-button type="submit">{{ __('geo.cancel') }}</x-secondary-button></form>
                @endcan
            @endif
        </div>

        @if ($score)
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-5">
                <x-stat-card :label="__('geo.score')" :value="$score->ai_visibility_score !== null ? $score->ai_visibility_score.'/100' : '—'" />
                <x-stat-card :label="__('geo.mention_rate')" :value="$score->mention_rate !== null ? $score->mention_rate.'%' : '—'" />
                <x-stat-card :label="__('geo.recommendation_rate')" :value="$score->recommendation_rate !== null ? $score->recommendation_rate.'%' : '—'" />
                <x-stat-card :label="__('geo.citation_rate')" :value="$score->citation_rate !== null ? $score->citation_rate.'%' : '—'" />
                <x-stat-card :label="__('geo.branded_rate')" :value="$score->branded_mention_rate !== null ? $score->branded_mention_rate.'%' : '—'" :hint="__('geo.branded_hint')" />
            </div>
            @if ($score->status !== 'ok')
                <p class="text-sm text-gray-600">{{ __('geo.insufficient', ['count' => $score->valid_observations, 'min' => config('visilumo.ai.geo.min_observations')]) }}</p>
            @endif
        @endif

        <div class="bg-white shadow-sm rounded-lg p-6">
            <h3 class="font-semibold text-navy mb-1">{{ __('geo.answers') }}</h3>
            <p class="text-xs text-gray-500 mb-3">{{ __('geo.order_note') }}</p>
            <ul class="divide-y divide-gray-100">
                @foreach ($responses as $response)
                    <li class="py-3" x-data="{ open: false }">
                        <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                            <div class="min-w-0"><span class="text-gray-800" dir="auto">{{ $response->query_text }}</span>
                                <span class="text-xs text-gray-400" dir="ltr">· {{ $response->provider }} #{{ $response->sample_index }}</span></div>
                            <div class="flex items-center gap-2 text-xs">
                                @php $own = $response->mentions->firstWhere('entity_type', 'business'); @endphp
                                @if ($response->status !== 'completed')
                                    <span class="text-red-700">{{ __('geo.response_status.'.$response->status) }}</span>
                                @elseif ($own)
                                    <span class="rounded bg-teal-50 px-2 py-0.5 text-teal-800">{{ __('geo.mentioned') }} · {{ $own->mention_type->label() }}</span>
                                @else
                                    <span class="rounded bg-gray-100 px-2 py-0.5 text-gray-600">{{ __('geo.not_mentioned') }}</span>
                                @endif
                                @if ($response->is_branded)<span class="text-gray-400">{{ __('geo.branded') }}</span>@endif
                                @if ($response->response_text !== null)
                                    <button type="button" class="text-navy-600 hover:underline" @click="open = !open">{{ __('geo.show_answer') }}</button>
                                @endif
                            </div>
                        </div>
                        @if ($response->mentions->where('entity_type', '!=', 'business')->isNotEmpty())
                            <div class="mt-1 text-xs text-gray-500">{{ __('geo.also_mentioned') }}: {{ $response->mentions->where('entity_type', '!=', 'business')->pluck('entity_name')->implode(', ') }}</div>
                        @endif
                        @if ($response->response_text !== null)
                            <div x-show="open" x-cloak class="mt-2 rounded bg-gray-50 p-3">
                                <x-ai.text :text="$response->response_text" />
                                @if (! empty($response->citations))
                                    <div class="mt-2 text-xs text-gray-500">{{ __('geo.citations') }}:
                                        @foreach (\App\Modules\Ai\Support\SafeLink::filterCitations((array) $response->citations) as $c)
                                            <a href="{{ $c['url'] }}" target="_blank" rel="nofollow noopener noreferrer" class="text-navy-600 underline" dir="ltr">{{ \App\Modules\Ai\Support\SafeLink::host($c['url']) }}</a>@if (! $loop->last), @endif
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
        <p class="text-xs text-gray-400">{{ __('geo.disclaimer') }}</p>
    </div>
</x-app-layout>
