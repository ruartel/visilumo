<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('organizations.create') }}</h2>
    </x-slot>
    <div class="max-w-xl mx-auto sm:px-6 lg:px-8 px-4">
        <form method="POST" action="{{ route('organizations.store') }}" class="bg-white shadow-sm rounded-lg p-6 space-y-4">
            @csrf
            <p class="text-sm text-gray-600">{{ __('organizations.create_help') }}</p>
            <div>
                <x-input-label for="name" :value="__('organizations.fields.name')" />
                <x-text-input id="name" name="name" class="mt-1 block w-full" :value="old('name')" required maxlength="120" autofocus />
                <x-input-error class="mt-2" :messages="$errors->get('name')" />
            </div>
            <x-primary-button>{{ __('common.save') }}</x-primary-button>
        </form>
    </div>
</x-app-layout>
