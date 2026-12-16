@props(['show' => true])
@if ($show)
    <p {{ $attributes->merge(['class' => 'rounded-md bg-purple-50 p-3 text-sm text-purple-700']) }}>{{ __('ai.simulated_notice') }}</p>
@endif
