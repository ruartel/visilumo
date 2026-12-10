<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('businesses.add') }}</h2>
    </x-slot>
    <div class="max-w-3xl mx-auto sm:px-6 lg:px-8 px-4">
        <form method="POST" action="{{ route('businesses.store') }}" class="bg-white shadow-sm rounded-lg p-6 space-y-6">
            @csrf
            @include('businesses._form')
            <div class="flex justify-end gap-3">
                <a href="{{ route('businesses.index') }}" class="px-4 py-2 text-sm text-gray-600">{{ __('common.cancel') }}</a>
                <x-primary-button>{{ __('common.save') }}</x-primary-button>
            </div>
        </form>
    </div>
</x-app-layout>
