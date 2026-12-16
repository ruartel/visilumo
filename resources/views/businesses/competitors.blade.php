<x-app-layout>
    @include('businesses._header', ['title' => __('competitors.title')])
    @include('businesses._nav', ['active' => 'competitors'])

    @php $dash = fn ($v) => $v === null ? '—' : $v; @endphp
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 px-4 space-y-6">
        <div class="bg-white shadow-sm rounded-lg p-6">
            <h3 class="font-semibold text-navy mb-1">{{ __('competitors.comparison') }}</h3>
            <p class="mb-4 text-xs text-gray-500">{{ __('competitors.comparison_note') }}</p>
            @if ($confirmed->isEmpty())
                <p class="text-sm text-gray-500">{{ __('competitors.none') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-gray-500">
                            <tr>
                                <th class="px-3 py-2 text-start font-medium"></th>
                                @foreach (['rating', 'reviews', 'search', 'performance', 'audit', 'completeness'] as $metric)
                                    <th class="px-3 py-2 text-start font-medium">{{ __('competitors.metrics.'.$metric) }}</th>
                                @endforeach
                                <th class="px-3 py-2"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @if ($own)
                                <tr class="bg-teal-50/40 font-medium">
                                    <td class="px-3 py-2">{{ __('competitors.you') }}</td>
                                    <td class="px-3 py-2 tabular-nums">{{ $dash($own['rating']) }}</td>
                                    <td class="px-3 py-2 tabular-nums">{{ $dash($own['reviews']) }}</td>
                                    <td class="px-3 py-2 tabular-nums">{{ $own['keywords'] ? $own['search'].'/'.$own['keywords'] : '—' }}</td>
                                    <td class="px-3 py-2 tabular-nums">{{ $dash($own['performance']) }}</td>
                                    <td class="px-3 py-2 tabular-nums">{{ $dash($own['audit']) }}</td>
                                    <td class="px-3 py-2 tabular-nums">{{ $dash($own['completeness']) }}</td>
                                    <td></td>
                                </tr>
                            @endif
                            @foreach ($confirmed as $competitor)
                                @php $s = $snapshots->get($competitor->id); @endphp
                                <tr>
                                    <td class="px-3 py-2">
                                        <div class="font-medium text-gray-800">{{ $competitor->name }}</div>
                                        @if ($competitor->domain)<div class="text-xs text-gray-400" dir="ltr">{{ $competitor->domain }}</div>@endif
                                        <div class="text-xs {{ $competitor->monitoring_enabled ? 'text-teal-700' : 'text-gray-400' }}">{{ $competitor->monitoring_enabled ? __('competitors.monitoring_on') : __('competitors.monitoring_off') }}</div>
                                    </td>
                                    <td class="px-3 py-2 tabular-nums">{{ $dash($s?->rating) }}</td>
                                    <td class="px-3 py-2 tabular-nums">{{ $dash($s?->review_count) }}</td>
                                    <td class="px-3 py-2 tabular-nums">{{ $s && $s->keywords_checked ? $s->search_appearances.'/'.$s->keywords_checked : '—' }}</td>
                                    <td class="px-3 py-2 tabular-nums">{{ $dash($s?->performance_score) }}</td>
                                    <td class="px-3 py-2 tabular-nums">{{ $dash($s?->audit_score) }}</td>
                                    <td class="px-3 py-2 tabular-nums">{{ $dash($s?->completeness) }}</td>
                                    <td class="px-3 py-2 text-end">
                                        @can('update', $business)
                                            <form method="POST" action="{{ route('businesses.competitors.monitoring', [$business, $competitor]) }}">
                                                @csrf
                                                <input type="hidden" name="enabled" value="{{ $competitor->monitoring_enabled ? 0 : 1 }}">
                                                <button class="text-xs text-navy-600 hover:underline">{{ $competitor->monitoring_enabled ? __('competitors.pause') : __('competitors.resume') }}</button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="bg-white shadow-sm rounded-lg p-6">
            <h3 class="font-semibold text-navy mb-1">{{ __('competitors.suggested') }}</h3>
            <p class="mb-4 text-xs text-gray-500">{{ __('scans.competitors.help') }}</p>
            <ul class="divide-y divide-gray-100">
                @forelse ($suggested as $competitor)
                    @php $breakdown = $competitor->relevance_breakdown ?? []; @endphp
                    <li class="flex flex-wrap items-start justify-between gap-3 py-3">
                        <div>
                            <div class="font-medium text-gray-800">{{ $competitor->name }} @if ($competitor->domain)<span class="text-xs text-gray-400" dir="ltr">({{ $competitor->domain }})</span>@endif</div>
                            <div class="text-xs text-gray-500">
                                {{ __('competitors.relevance', ['score' => $competitor->relevance_score ?? '—']) }}
                                @if (! empty($breakdown['sources']))
                                    · {{ __('competitors.found_in', ['sources' => collect($breakdown['sources'])->map(fn ($s) => __('competitors.sources.'.$s))->implode(', ')]) }}
                                @endif
                            </div>
                            <ul class="mt-1 flex flex-wrap gap-2 text-[11px] text-gray-500">
                                @foreach ($breakdown['factors'] ?? [] as $factor => $f)
                                    <li class="rounded bg-gray-50 px-2 py-0.5">{{ __('competitors.factors.'.$factor) }}: {{ $f['points'] === null ? __('scoring.no_data') : $f['points'].'/'.$f['max'] }}</li>
                                @endforeach
                            </ul>
                        </div>
                        @can('update', $business)
                            <div class="flex gap-2">
                                <form method="POST" action="{{ route('businesses.competitors.accept', [$business, $competitor]) }}">@csrf<button class="rounded-md bg-navy px-3 py-1.5 text-xs font-semibold text-white hover:bg-navy-700">{{ __('scans.competitors.track') }}</button></form>
                                <form method="POST" action="{{ route('businesses.competitors.dismiss', [$business, $competitor]) }}">@csrf<button class="rounded-md border border-gray-300 px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-50">{{ __('scans.competitors.dismiss') }}</button></form>
                            </div>
                        @endcan
                    </li>
                @empty
                    <li class="py-3 text-sm text-gray-500">{{ __('competitors.no_suggestions') }}</li>
                @endforelse
            </ul>
        </div>

        @can('update', $business)
            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="font-semibold text-navy mb-3">{{ __('competitors.add_manual') }}</h3>
                <form method="POST" action="{{ route('businesses.competitors.store', $business) }}" class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                    @csrf
                    <x-text-input name="name" class="block w-full" :placeholder="__('businesses.fields.competitor_name')" required />
                    <x-text-input name="website_url" dir="ltr" class="block w-full" placeholder="https://" />
                    <x-secondary-button type="submit">{{ __('businesses.add_competitor') }}</x-secondary-button>
                    <x-input-error :messages="$errors->get('name')" /><x-input-error :messages="$errors->get('website_url')" />
                </form>
            </div>
        @endcan
    </div>
</x-app-layout>
