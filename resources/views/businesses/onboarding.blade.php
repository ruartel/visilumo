<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-navy leading-tight">{{ __('onboarding.title') }}</h2>
        <p class="text-sm text-gray-500">{{ __('onboarding.subtitle') }}</p>
    </x-slot>

    <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 px-4">
        <livewire:business-onboarding :business="$business" :start-step="$step" />
    </div>
</x-app-layout>
