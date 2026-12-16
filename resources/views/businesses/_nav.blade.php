{{-- Business dashboard tabs + demo-data notice. Expects $business, $active and optionally $scan. --}}
@php
    $tabs = [
        'overview' => route('businesses.show', $business),
        'search' => route('businesses.search', $business),
        'website' => route('businesses.website', $business),
        'competitors' => route('businesses.competitors.index', $business),
        'ai' => route('businesses.ai.show', $business),
        'geo' => route('businesses.geo.index', $business),
        'recommendations' => route('businesses.recommendations.index', $business),
        'plan' => route('businesses.plan.index', $business),
        'content' => route('businesses.content.index', $business),
        'advisor' => route('businesses.advisor.index', $business),
        'goals' => route('businesses.goals.edit', $business),
        'history' => route('businesses.scans.index', $business),
    ];
    $isDemo = $business->is_demo || (isset($scan) && $scan && app(\App\Modules\Scans\ScanDataLabel::class)->simulated($scan));
@endphp
<div class="max-w-7xl mx-auto sm:px-6 lg:px-8 px-4 mb-6 space-y-4">
    <nav class="flex flex-wrap gap-1 border-b border-gray-200" aria-label="{{ $business->name }}">
        @foreach ($tabs as $key => $url)
            <a href="{{ $url }}" @class([
                'px-4 py-2 text-sm font-medium -mb-px border-b-2',
                'border-gold text-navy' => $active === $key,
                'border-transparent text-gray-500 hover:text-navy' => $active !== $key,
            ]) @if ($active === $key) aria-current="page" @endif>{{ __('businesses.tabs.'.$key) }}</a>
        @endforeach
    </nav>
    @if ($isDemo)
        <p class="rounded-md bg-purple-50 p-3 text-sm text-purple-700">{{ __('businesses.demo_data') }}</p>
    @endif
</div>
