<x-app-layout>
    @include('businesses._header', ['title' => __('ai.overview.title')])
    @include('businesses._nav', ['active' => 'ai'])

    @php
        $labels = $report ? (array) (($report->context ?? [])['evidence'] ?? []) : [];
        $simulated = $report && $report->provider === 'fake';
        $sections = $report ? $report->findings->groupBy('section') : collect();
    @endphp

    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 px-4 space-y-6">
        <div class="bg-white shadow-sm rounded-lg p-6 flex flex-wrap items-start justify-between gap-4">
            <div class="max-w-2xl">
                <h3 class="font-semibold text-navy">{{ __('ai.overview.heading') }}</h3>
                <p class="mt-1 text-sm text-gray-500">{{ __('ai.overview.intro') }}</p>
                @if ($report)
                    <p class="mt-2 text-xs text-gray-400">
                        {{ __('ai.overview.meta', ['version' => $report->version, 'date' => ($report->generated_at ?? $report->created_at)->translatedFormat('j M Y, H:i')]) }}
                        · {{ __('ai.overview.depth.'.$report->depth) }}
                        @if ($report->model) · <span dir="ltr">{{ $report->provider }}/{{ $report->model }}</span>@endif
                    </p>
                @endif
            </div>
            @can('useAi', $business)
                @if (! $scan)
                    <p class="text-sm text-gray-500">{{ __('ai.errors.no_scan') }}</p>
                @elseif ($aiAvailable)
                    <form method="POST" action="{{ route('businesses.ai.store', $business) }}" class="flex items-center gap-2">
                        @csrf
                        <select name="locale" class="rounded-md border-gray-300 text-sm" aria-label="{{ __('ai.language') }}">
                            <option value="he" @selected(app()->getLocale() === 'he')>עברית</option>
                            <option value="en" @selected(app()->getLocale() === 'en')>English</option>
                        </select>
                        <x-primary-button>{{ $report ? __('ai.overview.refresh') : __('ai.overview.generate') }}</x-primary-button>
                    </form>
                @else
                    <p class="text-sm text-gray-500">{{ __('ai.errors.feature_disabled') }}</p>
                @endif
            @endcan
        </div>

        @if (! $report)
            <div class="bg-white shadow-sm rounded-lg p-6 text-sm text-gray-500">{{ __('ai.overview.empty') }}</div>
        @else
            <x-ai.simulated :show="$simulated" />

            @if (in_array($report->status, ['pending', 'running'], true))
                <div class="rounded-md bg-blue-50 p-4 text-sm text-blue-800" role="status">{{ __('ai.overview.in_progress') }}</div>
            @elseif ($report->status === 'failed')
                <div class="rounded-md bg-red-50 p-4 text-sm text-red-800" role="alert">{{ __('ai.overview.failed') }}</div>
            @elseif ($report->status === 'partial')
                <div class="rounded-md bg-gold-50 p-4 text-sm text-gold-700">{{ __('ai.overview.partial') }}</div>
            @endif

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <div class="lg:col-span-2 space-y-6">
                    @if ($report->summary)
                        <div class="bg-white shadow-sm rounded-lg p-6">
                            <div class="mb-2 flex items-center gap-2">
                                <h3 class="font-semibold text-navy">{{ __('ai.overview.summary') }}</h3>
                                <x-provenance value="recommendation" />
                            </div>
                            <x-ai.text :text="$report->summary" />
                            <p class="mt-3 text-xs text-gray-400">{{ __('ai.overview.score_note') }}</p>
                        </div>
                    @endif

                    @foreach (['priorities', 'strengths', 'weaknesses', 'problems', 'growth_opportunities', 'competitive_advantages', 'competitive_disadvantages', 'reputation_insights', 'website_opportunities', 'search_opportunities'] as $section)
                        @if ($sections->has($section))
                            <div class="bg-white shadow-sm rounded-lg p-6">
                                <h3 class="font-semibold text-navy mb-3">{{ __('ai.sections.'.$section) }}</h3>
                                <ul class="space-y-3">
                                    @foreach ($sections[$section] as $finding)
                                        <li class="border-s-2 border-gray-100 ps-3">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="font-medium text-gray-800">{{ $finding->title }}</span>
                                                <x-ai.kind :kind="$finding->kind" />
                                                @if ($finding->confidence)<span class="text-xs text-gray-400">{{ __('ai.confidence', ['level' => \App\Enums\Level::from($finding->confidence)->label()]) }}</span>@endif
                                            </div>
                                            @if ($finding->body)<x-ai.text :text="$finding->body" class="mt-1" />@endif
                                            <x-ai.evidence :ids="$finding->evidence_ids" :labels="$labels" />
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    @endforeach

                    @if ($report->competitorAnalysis)
                        @php $ca = (array) $report->competitorAnalysis->content; @endphp
                        <div class="bg-white shadow-sm rounded-lg p-6 space-y-4">
                            <h3 class="font-semibold text-navy">{{ __('ai.competitors.title') }}</h3>
                            @if (! empty($ca['summary']))<x-ai.text :text="$ca['summary']" />@endif
                            @foreach ((array) ($ca['competitors'] ?? []) as $row)
                                <div class="rounded border border-gray-100 p-3">
                                    <div class="font-medium text-gray-800">{{ $row['name'] ?? $row['competitor_ref'] }}</div>
                                    <div class="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-2 text-sm">
                                        <div><div class="text-xs text-gray-500">{{ __('ai.competitors.strengths') }}</div>
                                            <ul class="list-disc ps-5">@foreach ((array) ($row['strengths'] ?? []) as $i)<li>{{ $i['title'] }}</li>@endforeach</ul></div>
                                        <div><div class="text-xs text-gray-500">{{ __('ai.competitors.weaknesses') }}</div>
                                            <ul class="list-disc ps-5">@foreach ((array) ($row['weaknesses'] ?? []) as $i)<li>{{ $i['title'] }}</li>@endforeach</ul></div>
                                    </div>
                                </div>
                            @endforeach
                            @if (! empty($ca['gaps']))
                                <div>
                                    <div class="text-sm font-medium text-gray-700 mb-1">{{ __('ai.competitors.gaps') }}</div>
                                    <ul class="space-y-2 text-sm">
                                        @foreach ($ca['gaps'] as $gap)
                                            <li><span class="font-medium">{{ $gap['title'] }}</span> <x-ai.kind :kind="$gap['kind']" /> <span class="text-gray-600">{{ $gap['detail'] }}</span>
                                                <x-ai.evidence :ids="$gap['evidence_ids'] ?? []" :labels="$labels" /></li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        </div>
                    @endif
                </div>

                <div class="space-y-6">
                    @if ($report->reputationAnalysis)
                        @php $ra = $report->reputationAnalysis; $rc = (array) $ra->content; @endphp
                        <div class="bg-white shadow-sm rounded-lg p-6 space-y-3">
                            <h3 class="font-semibold text-navy">{{ __('ai.reputation.title') }}</h3>
                            <p class="text-xs text-gray-500">{{ __('ai.reputation.sample', ['count' => $ra->sample_size, 'total' => $ra->total_review_count ?? '—', 'date' => $ra->sample_collected_at?->translatedFormat('j M Y') ?? '—']) }}</p>
                            @if (! empty($rc['summary']))<x-ai.text :text="$rc['summary']" />@endif
                            <ul class="space-y-2 text-sm">
                                @foreach ((array) ($rc['themes'] ?? []) as $theme)
                                    <li><span class="font-medium">{{ $theme['title'] }}</span>
                                        <span class="text-xs {{ $theme['sentiment'] === 'negative' ? 'text-red-700' : ($theme['sentiment'] === 'positive' ? 'text-teal-700' : 'text-gray-500') }}">{{ __('ai.reputation.sentiment.'.$theme['sentiment']) }} · {{ trans_choice('ai.reputation.reviews', $theme['review_count'], ['count' => $theme['review_count']]) }}</span>
                                        <div class="text-gray-600">{{ $theme['detail'] }}</div></li>
                                @endforeach
                            </ul>
                            @if (! empty($rc['response_drafts']))
                                <div class="border-t pt-3">
                                    <div class="text-sm font-medium text-gray-700">{{ __('ai.reputation.drafts') }}</div>
                                    <p class="text-xs text-gray-500 mb-2">{{ __('ai.reputation.drafts_note') }}</p>
                                    @foreach ($rc['response_drafts'] as $draft)
                                        <div x-data="{ copied: false }" class="mb-3">
                                            <textarea rows="4" class="w-full rounded-md border-gray-300 text-sm" x-ref="t">{{ $draft['draft'] }}</textarea>
                                            <button type="button" class="text-xs text-navy-600 hover:underline" @click="navigator.clipboard.writeText($refs.t.value); copied = true">
                                                <span x-show="!copied">{{ __('ai.copy') }}</span><span x-show="copied" x-cloak>{{ __('ai.copied') }}</span>
                                            </button>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endif

                    @if ($report->opportunities->isNotEmpty())
                        <div class="bg-white shadow-sm rounded-lg p-6">
                            <h3 class="font-semibold text-navy mb-3">{{ __('ai.opportunities.title') }}</h3>
                            <ul class="space-y-3 text-sm">
                                @foreach ($report->opportunities as $o)
                                    <li>
                                        <div class="font-medium text-gray-800">{{ $o->title }}</div>
                                        <div class="text-xs text-gray-500">{{ __('ai.opportunities.category.'.$o->category) }} · {{ __('ai.impact', ['level' => $o->impact->label()]) }} · {{ __('ai.effort', ['level' => $o->effort->label()]) }}</div>
                                        <div class="text-gray-600">{{ $o->description }}</div>
                                        <x-ai.evidence :ids="$o->evidence_ids" :labels="$labels" />
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if ($sections->has('missing_information'))
                        <div class="bg-white shadow-sm rounded-lg p-6">
                            <h3 class="font-semibold text-navy mb-2">{{ __('ai.sections.missing_information') }}</h3>
                            <ul class="list-disc ps-5 text-sm text-gray-600">
                                @foreach ($sections['missing_information'] as $m)<li>{{ $m->title }}@if ($m->body) — {{ $m->body }}@endif</li>@endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="bg-white shadow-sm rounded-lg p-6">
                        <h3 class="font-semibold text-navy mb-2">{{ __('ai.overview.components') }}</h3>
                        <ul class="text-sm space-y-1">
                            @foreach ((array) $report->components as $name => $state)
                                <li class="flex justify-between gap-2"><span>{{ __('ai.components.'.$name) }}</span>
                                    <span class="text-gray-500">{{ __('ai.component_status.'.($state['status'] ?? 'pending')) }}</span></li>
                            @endforeach
                        </ul>
                        @if ($reports->count() > 1)
                            <div class="mt-4 border-t pt-3 text-sm">
                                <div class="text-gray-500 mb-1">{{ __('ai.overview.history') }}</div>
                                @foreach ($reports as $r)
                                    <a href="{{ route('businesses.ai.show', [$business, 'report' => $r->id]) }}" @class(['block hover:underline', 'font-semibold text-navy' => $r->id === $report->id, 'text-gray-600' => $r->id !== $report->id])>
                                        v{{ $r->version }} · {{ $r->created_at->translatedFormat('j M Y') }} · {{ __('ai.report_status.'.$r->status) }}</a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @endif
        <p class="text-xs text-gray-400">{{ __('ai.disclaimer') }}</p>
    </div>
</x-app-layout>
