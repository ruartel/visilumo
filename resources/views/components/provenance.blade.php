@props(['value'])
@php
    $value = $value instanceof \App\Enums\DataProvenance ? $value : \App\Enums\DataProvenance::tryFrom((string) $value);
    $classes = match ($value) {
        \App\Enums\DataProvenance::Verified => 'bg-teal-50 text-teal-800',
        \App\Enums\DataProvenance::Estimated => 'bg-gold-50 text-gold-700',
        \App\Enums\DataProvenance::Simulated => 'bg-purple-50 text-purple-700',
        \App\Enums\DataProvenance::Recommendation => 'bg-navy-50 text-navy',
        default => 'bg-gray-100 text-gray-600',
    };
@endphp
@if ($value)
    <span {{ $attributes->merge(['class' => "inline-block rounded px-2 py-0.5 text-xs font-medium {$classes}"]) }}>{{ __('scans.provenance.'.$value->value) }}</span>
@endif
