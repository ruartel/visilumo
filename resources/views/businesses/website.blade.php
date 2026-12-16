<x-app-layout>
    @include('businesses._header', ['title' => __('website.title')])
    @include('businesses._nav', ['active' => 'website'])

    @php
        $statusColor = ['pass' => 'text-teal-700', 'warn' => 'text-gold-700', 'fail' => 'text-red-600', 'not_applicable' => 'text-gray-400', 'not_collected' => 'text-gray-400'];
        $fmt = fn ($key, $v) => $v === null ? '—' : (in_array($key, ['cls'], true) ? number_format((float) $v, 2) : ($key === 'cls_x100' ? number_format($v / 100, 2) : number_format($v / 1000, 1).' s'));
    @endphp
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 px-4 space-y-6">
        @if (! $audit && $performance->isEmpty())
            <div class="bg-white shadow-sm rounded-lg p-6 text-sm text-gray-500">{{ __('website.none') }}</div>
        @endif

        @if ($audit)
            <div class="bg-white shadow-sm rounded-lg p-6">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h3 class="font-semibold text-navy">{{ __('website.audit') }}</h3>
                        <p class="text-xs text-gray-500" dir="ltr">{{ $audit->final_url ?? $audit->url }}</p>
                        <p class="text-xs text-gray-500">{{ __('website.pages_crawled', ['count' => $audit->pages_crawled, 'limit' => $audit->page_limit]) }}</p>
                        <x-provenance :value="$audit->provenance" class="mt-1" />
                    </div>
                    <div class="flex gap-6">
                        @foreach (['technical' => $audit->technical_score, 'onpage' => $audit->onpage_score, 'conversion' => $audit->conversion_score] as $key => $value)
                            <div class="text-center">
                                <div class="text-2xl font-semibold tabular-nums {{ $value === null ? 'text-gray-400' : 'text-navy' }}">{{ $value ?? '—' }}</div>
                                <div class="text-xs text-gray-500">{{ __('website.sections.'.$key) }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
                <p class="mt-3 text-xs text-gray-400">{{ __('website.not_executed') }}</p>

                <div class="mt-4 grid grid-cols-1 gap-6 md:grid-cols-3">
                    @foreach (['technical', 'onpage', 'conversion'] as $section)
                        <div>
                            <h4 class="mb-2 text-sm font-semibold text-gray-700">{{ __('website.sections.'.$section) }}</h4>
                            <ul class="space-y-1 text-sm">
                                @foreach ($audit->checks->where('category', $section) as $check)
                                    <li class="flex items-center justify-between gap-2">
                                        <span class="text-gray-700">{{ __('website.checks.'.$check->check_key) }}</span>
                                        <span class="shrink-0 text-xs font-medium {{ $statusColor[$check->status->value] }}">{{ $check->status->label() }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>

                @if ($audit->pages->isNotEmpty())
                    <details class="mt-4 text-sm">
                        <summary class="cursor-pointer text-navy-600">{{ __('website.pages') }} ({{ $audit->pages->count() }})</summary>
                        <table class="mt-2 min-w-full text-xs">
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($audit->pages as $page)
                                    <tr>
                                        <td class="py-1 pe-3 text-start" dir="ltr">{{ \Illuminate\Support\Str::limit($page->final_url ?? $page->url, 80) }}</td>
                                        <td class="py-1 pe-3 tabular-nums">{{ $page->http_status ?? '—' }}</td>
                                        <td class="py-1 text-gray-600" dir="auto">{{ \Illuminate\Support\Str::limit($page->title ?? '—', 60) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </details>
                @endif
            </div>
        @endif

        @if ($performance->isNotEmpty())
            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="font-semibold text-navy mb-4">{{ __('website.speed') }}</h3>
                <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    @foreach (['mobile', 'desktop'] as $strategy)
                        @php $p = $performance->get($strategy); @endphp
                        @continue(! $p)
                        <div class="rounded-md border border-gray-100 p-4">
                            <div class="flex items-center justify-between">
                                <h4 class="font-semibold text-gray-800">{{ __('website.strategy.'.$strategy) }}</h4>
                                <x-provenance :value="$p->provenance" />
                            </div>
                            @if ($p->status !== 'completed')
                                <p class="mt-2 text-sm text-gray-500">{{ __('evidence.availability.provider_unavailable') }}</p>
                            @else
                                <div class="mt-3 grid grid-cols-4 gap-2 text-center">
                                    @foreach ($p->categoryScores() as $key => $value)
                                        <div>
                                            <div class="text-xl font-semibold tabular-nums {{ $value === null ? 'text-gray-400' : ($value >= 90 ? 'text-teal-700' : ($value >= 50 ? 'text-gold-700' : 'text-red-600')) }}">{{ $value ?? '—' }}</div>
                                            <div class="text-[11px] text-gray-500">{{ __('website.scores.'.$key) }}</div>
                                        </div>
                                    @endforeach
                                </div>
                                <h5 class="mt-4 text-xs font-semibold text-gray-600">{{ __('website.lab') }}</h5>
                                <dl class="mt-1 grid grid-cols-2 gap-x-4 gap-y-1 text-xs">
                                    @foreach ($p->lab_metrics ?? [] as $key => $value)
                                        <dt class="text-gray-500">{{ __('website.metrics.'.$key) }}</dt><dd class="text-end tabular-nums" dir="ltr">{{ $fmt($key, $value) }}</dd>
                                    @endforeach
                                </dl>
                                <h5 class="mt-4 text-xs font-semibold text-gray-600">{{ __('website.field') }}</h5>
                                @if ($p->field_metrics)
                                    @if ($p->field_scope === 'origin')<p class="text-[11px] text-gray-400">{{ __('website.field_origin') }}</p>@endif
                                    <dl class="mt-1 grid grid-cols-2 gap-x-4 gap-y-1 text-xs">
                                        @foreach ($p->field_metrics as $key => $m)
                                            <dt class="text-gray-500">{{ __('website.metrics.'.$key) }}</dt>
                                            <dd class="text-end tabular-nums"><span dir="ltr">{{ $fmt($key, $m['percentile']) }}</span> · {{ __('website.field_categories.'.($m['category'] ?? 'NONE')) }}</dd>
                                        @endforeach
                                    </dl>
                                @else
                                    <p class="mt-1 text-xs text-gray-500">{{ __('website.field_none') }}</p>
                                @endif
                                <p class="mt-3 text-[11px] text-gray-400" dir="ltr">Lighthouse {{ $p->lighthouse_version ?? '—' }} · {{ $p->analyzed_at?->toDateTimeString() }} UTC</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</x-app-layout>
