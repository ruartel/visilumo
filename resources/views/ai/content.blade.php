<x-app-layout>
    @include('businesses._header', ['title' => __('ai.content.title'), 'scan' => null])
    @include('businesses._nav', ['active' => 'content'])

    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 px-4 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6">
            @can('useAi', $business)
                <form method="POST" action="{{ route('businesses.content.store', $business) }}" class="bg-white shadow-sm rounded-lg p-6 space-y-3" x-data="{ type: '{{ old('content_type', 'meta_description') }}' }">
                    @csrf
                    <h3 class="font-semibold text-navy">{{ __('ai.content.new') }}</h3>
                    <div><x-input-label for="content_type" :value="__('ai.content.type')" />
                        <select id="content_type" name="content_type" x-model="type" class="mt-1 w-full rounded-md border-gray-300 text-sm">
                            @foreach ($types as $type)<option value="{{ $type->value }}">{{ $type->label() }}</option>@endforeach
                        </select></div>
                    <div><x-input-label for="locale" :value="__('ai.language')" />
                        <select id="locale" name="locale" class="mt-1 w-full rounded-md border-gray-300 text-sm">
                            <option value="he" @selected(app()->getLocale() === 'he')>עברית</option><option value="en" @selected(app()->getLocale() === 'en')>English</option>
                        </select></div>
                    <div x-show="type === 'review_response'" x-cloak><x-input-label for="review_text" :value="__('ai.content.review_text')" />
                        <textarea id="review_text" name="review_text" rows="3" maxlength="1500" class="mt-1 w-full rounded-md border-gray-300 text-sm">{{ old('review_text') }}</textarea>
                        <x-input-error :messages="$errors->get('review_text')" /></div>
                    <div><x-input-label for="instructions" :value="__('ai.content.instructions')" />
                        <textarea id="instructions" name="instructions" rows="2" maxlength="500" class="mt-1 w-full rounded-md border-gray-300 text-sm">{{ old('instructions') }}</textarea></div>
                    <x-primary-button>{{ __('ai.content.generate') }}</x-primary-button>
                    <p class="text-xs text-gray-400">{{ __('ai.content.note') }}</p>
                </form>
            @endcan
            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="font-semibold text-navy mb-2">{{ __('ai.content.history') }}</h3>
                @forelse ($history as $item)
                    <a href="{{ route('businesses.content.index', [$business, 'content' => $item->id]) }}" @class(['block py-1 text-sm hover:underline', 'font-semibold text-navy' => $selected && $selected->id === $item->id, 'text-gray-600' => ! $selected || $selected->id !== $item->id])>
                        {{ $item->content_type->label() }} · {{ $item->created_at->translatedFormat('j M, H:i') }}@if ($item->status === 'draft') · {{ __('ai.content.draft') }}@endif</a>
                @empty
                    <p class="text-sm text-gray-500">{{ __('ai.content.empty') }}</p>
                @endforelse
            </div>
        </div>

        <div class="lg:col-span-2">
            @if ($selected)
                @php $notes = (array) $selected->notes; @endphp
                <div class="bg-white shadow-sm rounded-lg p-6 space-y-4" x-data="{ copied: false }">
                    <x-ai.simulated :show="(bool) ($notes['simulated'] ?? false)" />
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="font-semibold text-navy">{{ $selected->content_type->label() }}</h3>
                        <x-provenance value="recommendation" />
                    </div>
                    <form method="POST" action="{{ route('businesses.content.update', [$business, $selected]) }}" class="space-y-2">
                        @csrf @method('PUT')
                        <textarea x-ref="text" name="content" rows="12" maxlength="10000" dir="{{ $selected->locale === 'en' ? 'ltr' : 'rtl' }}" class="w-full rounded-md border-gray-300 text-sm" @cannot('update', $business) readonly @endcannot>{{ $selected->content }}</textarea>
                        <div class="flex flex-wrap items-center gap-3">
                            <button type="button" class="text-sm text-navy-600 hover:underline" @click="navigator.clipboard.writeText($refs.text.value); copied = true">
                                <span x-show="!copied">{{ __('ai.copy') }}</span><span x-show="copied" x-cloak>{{ __('ai.copied') }}</span></button>
                            @can('update', $business)<x-secondary-button type="submit">{{ __('ai.content.save_draft') }}</x-secondary-button>@endcan
                        </div>
                    </form>
                    @if (! empty($notes['claims_to_verify']))
                        <div class="rounded-md bg-gold-50 p-3 text-sm text-gold-700"><div class="font-medium">{{ __('ai.content.verify') }}</div>
                            <ul class="list-disc ps-5">@foreach ($notes['claims_to_verify'] as $c)<li>{{ $c }}</li>@endforeach</ul></div>
                    @endif
                    @if (! empty($notes['notes']))
                        <ul class="list-disc ps-5 text-xs text-gray-500">@foreach ($notes['notes'] as $n)<li>{{ $n }}</li>@endforeach</ul>
                    @endif
                    <div class="flex flex-wrap gap-3 border-t pt-3">
                        @can('useAi', $business)
                            <form method="POST" action="{{ route('businesses.content.store', $business) }}">@csrf
                                <input type="hidden" name="content_type" value="{{ $selected->content_type->value }}">
                                <input type="hidden" name="locale" value="{{ $selected->locale }}">
                                <input type="hidden" name="parent_id" value="{{ $selected->id }}">
                                <x-secondary-button type="submit">{{ __('ai.content.regenerate') }}</x-secondary-button></form>
                        @endcan
                        @can('update', $business)
                            <form method="POST" action="{{ route('businesses.content.destroy', [$business, $selected]) }}">@csrf @method('DELETE')
                                <button class="text-sm text-red-600 hover:underline">{{ __('ai.content.delete') }}</button></form>
                        @endcan
                    </div>
                    <p class="text-xs text-gray-400">{{ __('ai.content.never_published') }}</p>
                </div>
            @else
                <div class="bg-white shadow-sm rounded-lg p-6 text-sm text-gray-500">{{ __('ai.content.pick') }}</div>
            @endif
        </div>
    </div>
</x-app-layout>
