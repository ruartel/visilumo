@props(['kind'])
@php
    $kind = $kind instanceof \App\Enums\InsightKind ? $kind : \App\Enums\InsightKind::tryFrom((string) $kind);
    $classes = match ($kind) {
        \App\Enums\InsightKind::Verified => 'bg-teal-50 text-teal-800',
        \App\Enums\InsightKind::Estimate, \App\Enums\InsightKind::Hypothesis => 'bg-gold-50 text-gold-700',
        \App\Enums\InsightKind::Missing => 'bg-gray-100 text-gray-600',
        \App\Enums\InsightKind::Recommendation => 'bg-navy-50 text-navy',
        default => 'bg-blue-50 text-blue-700',
    };
@endphp
@if ($kind)
    <span {{ $attributes->merge(['class' => "inline-block rounded px-2 py-0.5 text-xs font-medium {$classes}"]) }}>{{ $kind->label() }}</span>
@endif
