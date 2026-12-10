<div {{ $attributes->merge(['class' => 'flex items-center gap-2 text-sm']) }}>
    @foreach (\App\Enums\AppLocale::cases() as $locale)
        @if (app()->getLocale() === $locale->value)
            <span class="font-semibold text-gray-900" aria-current="true">{{ $locale->nativeName() }}</span>
        @else
            <a href="{{ route('locale.switch', $locale->value) }}" class="text-gray-500 hover:text-gray-700" hreflang="{{ $locale->value }}">{{ $locale->nativeName() }}</a>
        @endif
    @endforeach
</div>
