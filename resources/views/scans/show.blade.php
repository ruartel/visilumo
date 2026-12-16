<x-app-layout>
    @include('businesses._header', ['title' => __('scans.scan_of', ['name' => $scan->created_at->translatedFormat('j M Y, H:i')]), 'scan' => null])
    @include('businesses._nav', ['active' => 'history', 'scan' => $scan])

    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 px-4">
        <livewire:scan-progress :scan="$scan" />
    </div>
</x-app-layout>
