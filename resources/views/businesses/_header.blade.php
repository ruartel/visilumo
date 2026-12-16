<x-slot name="header">
    <div>
        <h2 class="font-semibold text-xl text-navy leading-tight">{{ $business->name }}</h2>
        <p class="text-sm text-gray-500">{{ $title }}@if ($scan) · {{ __('businesses.last_scan', ['date' => $scan->finished_at?->translatedFormat('j M Y, H:i') ?? $scan->created_at->translatedFormat('j M Y')]) }}@endif</p>
    </div>
</x-slot>
