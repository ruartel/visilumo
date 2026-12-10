<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Dashboard') }}</h2>
                <p class="text-sm text-gray-500">{{ $organization->name }} · {{ __('billing.plan') }}: {{ $plan->localizedName() }}</p>
            </div>
            @can('create', App\Models\Business::class)
                <a href="{{ route('businesses.create') }}" class="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">
                    {{ __('businesses.add') }}
                </a>
            @endcan
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6 px-4">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-stat-card :label="__('businesses.title')" :value="$businessCount.' / '.($businessLimit ?? '∞')" />
            <x-stat-card :label="__('dashboard.scans_this_month')" :value="$scansUsed.' / '.($scansLimit ?? '∞')" />
            <x-stat-card :label="__('organizations.team')" :value="$memberCount" />
            <x-stat-card :label="__('dashboard.visibility_score')" :value="'—'" :hint="__('dashboard.score_coming')" />
        </div>

        <div class="bg-white shadow-sm rounded-lg">
            <div class="border-b border-gray-100 px-6 py-4 flex items-center justify-between">
                <h3 class="font-semibold text-gray-800">{{ __('dashboard.recent_businesses') }}</h3>
                <a href="{{ route('businesses.index') }}" class="text-sm text-indigo-600 hover:underline">{{ __('common.view_all') }}</a>
            </div>
            @forelse ($businesses as $business)
                <a href="{{ route('businesses.show', $business) }}" class="flex items-center justify-between px-6 py-4 border-b border-gray-50 hover:bg-gray-50">
                    <div>
                        <div class="font-medium text-gray-900">{{ $business->name }}</div>
                        <div class="text-sm text-gray-500">{{ $business->category }}{{ $business->primaryLocation ? ' · '.$business->primaryLocation->city : '' }}</div>
                    </div>
                    <div class="text-sm text-gray-500 text-end">
                        {{ trans_choice('businesses.keywords_count', $business->keywords_count, ['count' => $business->keywords_count]) }}
                    </div>
                </a>
            @empty
                <div class="px-6 py-10 text-center text-gray-500">
                    <p>{{ __('businesses.empty') }}</p>
                </div>
            @endforelse
        </div>

        <p class="text-xs text-gray-400">{{ __('dashboard.data_notice') }}</p>
    </div>
</x-app-layout>
