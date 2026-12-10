<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $business->name }}</h2>
                <p class="text-sm text-gray-500">{{ $business->category }} · {{ $business->status->label() }}</p>
            </div>
            @can('update', $business)
                <a href="{{ route('businesses.edit', $business) }}" class="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">{{ __('businesses.edit') }}</a>
            @endcan
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 px-4 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2 space-y-6">
            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="font-semibold text-gray-800 mb-4">{{ __('businesses.details') }}</h3>
                <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 text-sm">
                    <div><dt class="text-gray-500">{{ __('businesses.fields.website_url') }}</dt>
                        <dd dir="ltr" class="text-start">
                            @if ($business->website_url)
                                <a href="{{ $business->website_url }}" target="_blank" rel="noopener noreferrer nofollow" class="text-indigo-600 hover:underline break-all">{{ $business->website_url }}</a>
                            @else — @endif
                        </dd></div>
                    <div><dt class="text-gray-500">{{ __('businesses.fields.phone') }}</dt><dd dir="ltr" class="text-start">{{ $business->phone ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">{{ __('businesses.fields.email') }}</dt><dd dir="ltr" class="text-start">{{ $business->email ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">{{ __('businesses.locations') }}</dt>
                        <dd>@foreach ($business->locations as $location){{ $location->address_line ? $location->address_line.', ' : '' }}{{ $location->city }}@if ($location->is_primary) <span class="text-xs text-gray-400">({{ __('businesses.primary') }})</span>@endif<br>@endforeach</dd></div>
                    @if ($business->description)
                        <div class="sm:col-span-2"><dt class="text-gray-500">{{ __('businesses.fields.description') }}</dt><dd class="whitespace-pre-line">{{ $business->description }}</dd></div>
                    @endif
                </dl>
            </div>

            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="font-semibold text-gray-800 mb-1">{{ __('businesses.visibility') }}</h3>
                <p class="text-sm text-gray-500">{{ __('businesses.visibility_coming') }}</p>
            </div>
        </div>

        <div class="space-y-6">
            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="font-semibold text-gray-800 mb-4">{{ __('businesses.keywords') }}</h3>
                <livewire:keyword-manager :business="$business" />
            </div>

            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="font-semibold text-gray-800 mb-4">{{ __('businesses.competitors') }}</h3>
                <ul class="space-y-2 mb-4">
                    @forelse ($business->competitors as $competitor)
                        <li class="flex items-center justify-between text-sm">
                            <span>{{ $competitor->name }} @if ($competitor->website_url)<span dir="ltr" class="text-gray-400">({{ parse_url($competitor->website_url, PHP_URL_HOST) }})</span>@endif</span>
                            @can('update', $business)
                                <form method="POST" action="{{ route('businesses.competitors.destroy', [$business, $competitor]) }}">
                                    @csrf @method('DELETE')
                                    <button class="text-red-600 text-xs hover:underline">{{ __('common.remove') }}</button>
                                </form>
                            @endcan
                        </li>
                    @empty
                        <li class="text-sm text-gray-500">{{ __('businesses.no_competitors') }}</li>
                    @endforelse
                </ul>
                @can('update', $business)
                    <form method="POST" action="{{ route('businesses.competitors.store', $business) }}" class="space-y-2">
                        @csrf
                        <x-text-input name="name" class="block w-full" :placeholder="__('businesses.fields.competitor_name')" required />
                        <x-text-input name="website_url" dir="ltr" class="block w-full" placeholder="https://" />
                        <x-input-error :messages="$errors->get('name')" /><x-input-error :messages="$errors->get('website_url')" />
                        <x-secondary-button type="submit">{{ __('businesses.add_competitor') }}</x-secondary-button>
                    </form>
                @endcan
            </div>
        </div>
    </div>
</x-app-layout>
