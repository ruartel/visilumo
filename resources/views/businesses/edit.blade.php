<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('businesses.edit') }}: {{ $business->name }}</h2>
    </x-slot>
    <div class="max-w-3xl mx-auto sm:px-6 lg:px-8 px-4 space-y-6">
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
