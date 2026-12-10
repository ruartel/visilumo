@props(['label', 'value', 'hint' => null])
<div class="bg-white shadow-sm rounded-lg p-5">
    <div class="text-sm text-gray-500">{{ $label }}</div>
    <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $value }}</div>
    @if ($hint)
        <div class="mt-1 text-xs text-gray-400">{{ $hint }}</div>
    @endif
</div>
