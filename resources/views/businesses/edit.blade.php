<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('businesses.edit') }}: {{ $business->name }}</h2>
    </x-slot>
    <div class="max-w-3xl mx-auto sm:px-6 lg:px-8 px-4 space-y-6">
        <section id="listing" class="bg-white shadow-sm rounded-lg p-6">
            <h3 class="font-semibold text-navy">{{ __('onboarding.google_listing') }}</h3>
            <p class="mt-1 text-sm text-gray-700">
                {{ $business->identity_provider_id ? __('onboarding.listing_linked', ['score' => $business->identity_match_score]) : __('onboarding.listing_not_linked') }}
            </p>
            <p class="mt-1 text-sm text-gray-500">{{ __('onboarding.listing_help') }}</p>
            <div class="mt-4 flex flex-wrap items-center gap-4">
                <a href="{{ route('businesses.onboarding.edit', [$business, 'step' => 2]) }}" class="inline-flex items-center rounded-md bg-navy px-4 py-2 text-sm font-semibold text-white hover:bg-navy-600">{{ $business->identity_provider_id ? __('onboarding.change_listing') : __('onboarding.discovery.search') }}</a>
                @unless ($business->identity_provider_id)
                    <a href="{{ \App\Models\ScanFinding::GOOGLE_ADD_LISTING_URL }}" target="_blank" rel="noopener noreferrer" class="text-sm text-navy-600 underline">{{ __('findings.google_add') }}</a>
                @endunless
            </div>
        </section>

        <form method="POST" action="{{ route('businesses.update', $business) }}" class="bg-white shadow-sm rounded-lg p-6 space-y-6">
            @csrf
            @method('PUT')
            @include('businesses._form')
            <div class="flex justify-end gap-3">
                <a href="{{ route('businesses.show', $business) }}" class="px-4 py-2 text-sm text-gray-600">{{ __('common.cancel') }}</a>
                <x-primary-button>{{ __('common.save') }}</x-primary-button>
            </div>
        </form>

        @can('delete', $business)
            <form method="POST" action="{{ route('businesses.destroy', $business) }}" class="bg-white shadow-sm rounded-lg p-6"
                  x-data @submit="if (! confirm(@js(__('businesses.delete_confirm')))) $event.preventDefault()">
                @csrf
                @method('DELETE')
                <h3 class="font-semibold text-red-700">{{ __('businesses.delete') }}</h3>
                <p class="mt-1 text-sm text-gray-600">{{ __('businesses.delete_help') }}</p>
                <x-danger-button class="mt-4">{{ __('businesses.delete') }}</x-danger-button>
            </form>
        @endcan
    </div>
</x-app-layout>
