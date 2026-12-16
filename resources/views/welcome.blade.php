<x-guest-layout>
    <div class="text-center space-y-4">
        <h1 class="text-2xl font-bold text-navy">{{ __('home.headline') }}</h1>
        <p class="text-gray-600">{{ __('home.subheadline') }}</p>
        <div class="flex justify-center gap-3 pt-2">
            @auth
                <a href="{{ route('dashboard') }}" class="rounded-md bg-gold px-4 py-2 text-sm font-semibold text-navy hover:bg-gold-400">{{ __('Dashboard') }}</a>
            @else
                <a href="{{ route('register') }}" class="rounded-md bg-gold px-4 py-2 text-sm font-semibold text-navy hover:bg-gold-400">{{ __('home.start_free') }}</a>
                <a href="{{ route('login') }}" class="rounded-md border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700">{{ __('Log in') }}</a>
            @endauth
        </div>
        <a href="{{ route('pricing') }}" class="inline-block text-sm text-navy-600 hover:underline">{{ __('billing.view_plans') }}</a>
    </div>
</x-guest-layout>
