<x-app-layout>
    @include('businesses._header', ['title' => __('search.title')])
    @include('businesses._nav', ['active' => 'search'])

    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 px-4 space-y-6">
        @if ($queries->isEmpty())
            <div class="bg-white shadow-sm rounded-lg p-6 text-sm text-gray-500">{{ __('search.none') }}</div>
        @else
            @php $completed = $queries->where('status', 'completed'); @endphp
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                @foreach ([
                    'checked' => $completed->count(),
                    'top3' => $completed->filter(fn ($q) => $q->organic_position && $q->organic_position <= 3)->count(),
                    'top10' => $completed->filter(fn ($q) => $q->organic_position && $q->organic_position <= 10)->count(),
                    'local' => $completed->whereNotNull('local_pack_position')->count(),
                ] as $key => $value)
                    <div class="bg-white shadow-sm rounded-lg p-4">
                        <div class="text-xs text-gray-500">{{ __('search.summary.'.$key) }}</div>
                        <div class="text-2xl font-semibold text-navy tabular-nums">{{ $value }}</div>
                    </div>
                @endforeach
            </div>
            <p class="text-xs text-gray-500">{{ __('search.separate_note') }} {{ __('keywords.no_volume') }}</p>

            <div class="bg-white shadow-sm rounded-lg overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-gray-500">
                        <tr>
                            <th class="px-4 py-3 text-start font-medium">{{ __('search.keyword') }}</th>
                            <th class="px-4 py-3 text-start font-medium">{{ __('search.organic_position') }}</th>
                            <th class="px-4 py-3 text-start font-medium">{{ __('search.local_pack') }}</th>
                            <th class="px-4 py-3 text-start font-medium">{{ __('search.ads') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($queries as $query)
                            <tr>
                                <td class="px-4 py-3 align-top">
                                    <div class="font-medium text-gray-800">{{ $query->keyword }}</div>
                                    <div class="text-xs text-gray-400">
                                        {{ $query->intent->label() }} ·
                                        {{ __('search.context', [
                                            'location' => $query->location ?? __('search.country'),
                                            'language' => strtoupper($query->language),
                                            'device' => __('search.devices.'.$query->device),
                                            'depth' => $query->max_results,
                                            'date' => $query->collected_at?->translatedFormat('j M Y') ?? '—',
                                        ]) }}
                                    </div>
                                    <x-provenance :value="$query->provenance" class="mt-1" />
                                </td>
                                @if ($query->status !== 'completed')
                                    <td colspan="3" class="px-4 py-3 align-top text-gray-500">{{ __('search.failed') }}</td>
                                @else
                                    <td class="px-4 py-3 align-top tabular-nums">
                                        @if ($query->organic_position)
                                            <span class="text-lg font-semibold text-navy">#{{ $query->organic_position }}</span>
                                        @else
                                            <span class="text-gray-500">{{ __('search.not_found', ['depth' => $query->max_results]) }}</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 align-top">
                                        @if ($query->local_pack_count === 0)
                                            <span class="text-gray-400">{{ __('search.no_pack') }}</span>
                                        @elseif ($query->local_pack_position)
                                            <span class="text-teal-700">{{ __('search.in_pack', ['position' => $query->local_pack_position]) }}</span>
                                        @else
                                            <span class="text-gray-600">{{ __('search.not_in_pack') }}</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 align-top text-gray-600">
                                        {{ $query->paid_count > 0 ? __('search.ads_count', ['count' => $query->paid_count]) : __('search.no_ads') }}
                                        @if ($query->paid_position)<div class="text-xs text-teal-700">{{ __('search.your_ad', ['position' => $query->paid_position]) }}</div>@endif
                                    </td>
                                @endif
                            </tr>
                            @if ($query->results->isNotEmpty())
                                <tr class="bg-gray-50/50">
                                    <td colspan="4" class="px-4 pb-3">
                                        <details>
                                            <summary class="cursor-pointer text-xs text-navy-600">{{ __('search.results_for', ['keyword' => $query->keyword]) }}</summary>
                                            <div class="mt-2 grid grid-cols-1 gap-4 md:grid-cols-3">
                                                @foreach (\App\Enums\SearchResultType::cases() as $type)
                                                    @php $items = $query->results->where('result_type', $type)->take(10); @endphp
                                                    <div>
                                                        <div class="mb-1 text-xs font-semibold text-gray-600">{{ $type->label() }}</div>
                                                        <ol class="space-y-1 text-xs">
                                                            @forelse ($items as $item)
                                                                <li class="flex gap-2 {{ $item->is_business ? 'font-semibold text-teal-800' : ($item->competitor_id ? 'text-gold-700' : 'text-gray-700') }}">
                                                                    <span class="tabular-nums">{{ $item->position }}.</span>
                                                                    <span class="min-w-0 truncate" dir="auto">{{ $item->title ?: $item->domain }}</span>
                                                                    <span class="shrink-0 text-gray-400" dir="ltr">{{ $item->domain }}</span>
                                                                    @if ($item->is_business)<span>· {{ __('search.you') }}</span>@elseif ($item->competitor_id)<span>· {{ __('search.competitor') }}</span>@endif
                                                                </li>
                                                            @empty
                                                                <li class="text-gray-400">—</li>
                                                            @endforelse
                                                        </ol>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </details>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-app-layout>
