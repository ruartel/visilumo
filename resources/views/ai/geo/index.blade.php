<x-app-layout>
    @include('businesses._header', ['title' => __('geo.title'), 'scan' => null])
    @include('businesses._nav', ['active' => 'geo'])

    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 px-4 space-y-6">
        <div class="rounded-md bg-navy-50 p-4 text-sm text-navy">{{ __('geo.disclaimer') }}</div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @if ($score && $score->status === 'ok')
                <x-stat-card :label="__('geo.score')" :value="$score->ai_visibility_score.'/100'" :hint="__('geo.score_hint')" />
                <x-stat-card :label="__('geo.mention_rate')" :value="$score->mention_rate.'%'" :hint="__('geo.observations', ['count' => $score->valid_observations])" />
                <x-stat-card :label="__('geo.recommendation_rate')" :value="$score->recommendation_rate.'%'" />
                <x-stat-card :label="__('geo.competitor_rate')" :value="$score->competitor_mention_rate.'%'" />
            @elseif ($score)
                <div class="sm:col-span-2 lg:col-span-4 rounded-lg bg-white p-5 shadow-sm text-sm text-gray-600">
                    {{ __('geo.insufficient', ['count' => $score->valid_observations, 'min' => config('visilumo.ai.geo.min_observations')]) }}
                </div>
            @else
                <div class="sm:col-span-2 lg:col-span-4 rounded-lg bg-white p-5 shadow-sm text-sm text-gray-600">{{ __('geo.no_runs') }}</div>
            @endif
        </div>

        @if ($history->count() > 1)
            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="font-semibold text-navy mb-2">{{ __('geo.trend') }}</h3>
                <p class="text-xs text-gray-500 mb-3">{{ __('geo.trend_note') }}</p>
                <div class="flex flex-wrap gap-4 text-sm">
                    @foreach ($history as $h)
                        <div><div class="text-gray-500 text-xs">{{ $h->computed_at->translatedFormat('j M') }}</div>
                            <div class="font-semibold tabular-nums">{{ $h->ai_visibility_score ?? '—' }}</div></div>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2 bg-white shadow-sm rounded-lg p-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
                    <div>
                        <h3 class="font-semibold text-navy">{{ __('geo.queries') }}</h3>
                        <p class="text-xs text-gray-500">{{ __('geo.active_count', ['count' => $activeCount, 'limit' => $activeLimit ?? '∞']) }}</p>
                    </div>
                    @can('update', $business)
                        <form method="POST" action="{{ route('businesses.geo.suggest', $business) }}">@csrf
                            <x-secondary-button type="submit">{{ __('geo.suggest') }}</x-secondary-button></form>
                    @endcan
                </div>
                @if ($queries->isEmpty())
                    <p class="text-sm text-gray-500">{{ __('geo.no_queries') }}</p>
                @else
                    <ul class="divide-y divide-gray-100">
                        @foreach ($queries as $query)
                            <li class="py-3" x-data="{ editing: false }">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div @class(['text-sm', 'text-gray-800' => $query->is_active, 'text-gray-400' => ! $query->is_active]) dir="auto">{{ $query->query_text }}</div>
                                        <div class="text-xs text-gray-400">{{ $query->query_type->label() }} · {{ strtoupper($query->locale) }} · v{{ $query->version }}@if ($query->is_branded) · {{ __('geo.branded') }}@endif</div>
                                    </div>
                                    @can('update', $business)
                                        <div class="flex items-center gap-3 text-xs">
                                            <form method="POST" action="{{ route('businesses.geo.queries.toggle', [$business, $query]) }}">@csrf
                                                <input type="hidden" name="active" value="{{ $query->is_active ? 0 : 1 }}">
                                                <button class="text-navy-600 hover:underline">{{ $query->is_active ? __('geo.deactivate') : __('geo.activate') }}</button></form>
                                            <button type="button" class="text-navy-600 hover:underline" @click="editing = !editing">{{ __('geo.edit') }}</button>
                                            <form method="POST" action="{{ route('businesses.geo.queries.destroy', [$business, $query]) }}">@csrf @method('DELETE')
                                                <button class="text-red-600 hover:underline">{{ __('geo.delete') }}</button></form>
                                        </div>
                                    @endcan
                                </div>
                                @can('update', $business)
                                    <form x-show="editing" x-cloak method="POST" action="{{ route('businesses.geo.queries.update', [$business, $query]) }}" class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-6">
                                        @csrf @method('PUT')
                                        <input name="query_text" value="{{ $query->query_text }}" maxlength="300" class="sm:col-span-4 rounded-md border-gray-300 text-sm" dir="auto">
                                        <select name="query_type" class="rounded-md border-gray-300 text-sm">
                                            @foreach (\App\Enums\GeoQueryType::cases() as $type)<option value="{{ $type->value }}" @selected($type === $query->query_type)>{{ $type->label() }}</option>@endforeach
                                        </select>
                                        <input type="hidden" name="locale" value="{{ $query->locale }}">
                                        <x-primary-button>{{ __('geo.save') }}</x-primary-button>
                                    </form>
                                @endcan
                            </li>
                        @endforeach
                    </ul>
                @endif

                @can('update', $business)
                    <form method="POST" action="{{ route('businesses.geo.queries.store', $business) }}" class="mt-4 grid grid-cols-1 gap-2 border-t pt-4 sm:grid-cols-6">
                        @csrf
                        <input name="query_text" value="{{ old('query_text') }}" maxlength="300" placeholder="{{ __('geo.new_placeholder') }}" class="sm:col-span-3 rounded-md border-gray-300 text-sm" dir="auto" required>
                        <select name="query_type" class="rounded-md border-gray-300 text-sm">
                            @foreach (\App\Enums\GeoQueryType::cases() as $type)<option value="{{ $type->value }}">{{ $type->label() }}</option>@endforeach
                        </select>
                        <select name="locale" class="rounded-md border-gray-300 text-sm">
                            <option value="he">עברית</option><option value="en">English</option>
                        </select>
                        <x-primary-button>{{ __('geo.add') }}</x-primary-button>
                        <x-input-error :messages="$errors->get('query_text')" class="sm:col-span-6" />
                    </form>
                    <p class="mt-2 text-xs text-gray-400">{{ __('geo.name_rule') }}</p>
                @endcan
            </div>

            <div class="space-y-6">
                <div class="bg-white shadow-sm rounded-lg p-6">
                    <h3 class="font-semibold text-navy mb-2">{{ __('geo.run_title') }}</h3>
                    <p class="text-sm text-gray-600">{{ __('geo.run_explainer', ['count' => $plannedRequests]) }}</p>
                    @can('useAi', $business)
                        @if ($geoAvailable && $plannedRequests > 0)
                            <form method="POST" action="{{ route('businesses.geo.runs.store', $business) }}" class="mt-3">@csrf
                                <x-primary-button>{{ __('geo.run_now') }}</x-primary-button></form>
                        @elseif (! $geoAvailable)
                            <p class="mt-2 text-sm text-gray-500">{{ __('ai.errors.feature_disabled') }}</p>
                        @endif
                    @endcan
                </div>
                <div class="bg-white shadow-sm rounded-lg p-6">
                    <h3 class="font-semibold text-navy mb-2">{{ __('geo.runs') }}</h3>
                    @forelse ($runs as $run)
                        <a href="{{ route('businesses.geo.runs.show', [$business, $run]) }}" class="flex justify-between gap-2 py-1 text-sm hover:underline">
                            <span>{{ $run->created_at->translatedFormat('j M Y, H:i') }}</span>
                            <span class="text-gray-500">{{ __('geo.run_status.'.$run->status) }} · {{ $run->completed_requests }}/{{ $run->planned_requests }}</span>
                        </a>
                    @empty
                        <p class="text-sm text-gray-500">{{ __('geo.no_runs') }}</p>
                    @endforelse
                </div>
                @if ($score && ! empty($score->competitors))
                    <div class="bg-white shadow-sm rounded-lg p-6">
                        <h3 class="font-semibold text-navy mb-2">{{ __('geo.competitors') }}</h3>
                        <ul class="text-sm space-y-1">
                            @foreach ($score->competitors as $c)
                                <li class="flex justify-between"><span>{{ $c['name'] }}</span><span class="tabular-nums text-gray-500">{{ $c['rate'] }}%</span></li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
