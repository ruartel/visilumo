<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-navy leading-tight">{{ __('scans.scan_of', ['name' => $business->name]) }}</h2>
                <p class="text-sm text-gray-500">{{ $scan->created_at->translatedFormat('j M Y, H:i') }}</p>
            </div>
            <div class="flex gap-3 text-sm">
                <a href="{{ route('businesses.show', $business) }}" class="text-navy-600 hover:underline">{{ __('scans.back_to_business') }}</a>
                <a href="{{ route('businesses.scans.index', $business) }}" class="text-navy-600 hover:underline">{{ __('scans.history') }}</a>
            </div>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 px-4">
        <livewire:scan-progress :scan="$scan" />
    </div>
</x-app-layout>
