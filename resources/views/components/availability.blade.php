@props(['value'])
@php
    $value = $value instanceof \App\Enums\DataAvailability ? $value : \App\Enums\DataAvailability::tryFrom((string) $value);
@endphp
@if ($value && $value !== \App\Enums\DataAvailability::Available)
    <span {{ $attributes->merge(['class' => 'inline-block rounded bg-gray-100 px-2 py-0.5 text-xs text-gray-600']) }}>{{ $value->label() }}</span>
@endif
