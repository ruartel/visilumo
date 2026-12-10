<x-guest-layout>
    <div class="w-full space-y-4">
        <h1 class="text-2xl font-bold text-gray-900 text-center">{{ __('billing.plans_title') }}</h1>
        @foreach ($plans as $plan)
            <div class="rounded-lg border border-gray-200 p-4">
                <div class="flex items-baseline justify-between">
                    <h2 class="font-semibold text-lg">{{ $plan->localizedName() }}</h2>
                    <div class="text-indigo-700 font-semibold">
                        @if ($plan->price_monthly_minor)
                            {{ \App\Support\Money::format($plan->price_monthly_minor, $plan->currency) }} / {{ __('billing.month') }}
                        @elseif ($plan->price_one_time_minor)
                            {{ \App\Support\Money::format($plan->price_one_time_minor, $plan->currency) }} · {{ __('billing.one_time') }}
                        @elseif ($plan->billing_type === \App\Enums\PlanBillingType::Custom)
                            {{ __('billing.custom_pricing') }}
                        @else
                            {{ __('billing.free') }}
                        @endif
                    </div>
                </div>
                @if ($plan->localizedDescription())
                    <p class="mt-1 text-sm text-gray-600">{{ $plan->localizedDescription() }}</p>
                @endif
                <ul class="mt-2 text-sm text-gray-700 space-y-1">
                    @foreach ($plan->featureLimits as $limit)
                        @php($feature = \App\Enums\Feature::tryFrom($limit->feature))
                        @if ($feature && $limit->limit_value !== 0)
                            <li>
                                {{ $feature->label() }}@unless ($feature->isBoolean()): {{ $limit->limit_value ?? __('billing.unlimited') }}@endunless
                            </li>
                        @endif
                    @endforeach
                </ul>
            </div>
        @endforeach
        <p class="text-xs text-gray-400 text-center">{{ __('billing.prices_include_vat_notice') }}</p>
    </div>
</x-guest-layout>
