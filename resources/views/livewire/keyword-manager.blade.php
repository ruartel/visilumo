<div>
    <ul class="flex flex-wrap gap-2 mb-4">
        @forelse ($keywords as $keyword)
            <li wire:key="kw-{{ $keyword->id }}" class="inline-flex items-center gap-1 rounded-full bg-indigo-50 px-3 py-1 text-sm text-indigo-800">
                <span>{{ $keyword->keyword }}</span>
                @if ($canEdit)
                    <button type="button" wire:click="remove({{ $keyword->id }})" class="text-indigo-400 hover:text-red-600" aria-label="{{ __('common.remove') }}">&times;</button>
                @endif
            </li>
        @empty
            <li class="text-sm text-gray-500">{{ __('businesses.no_keywords') }}</li>
        @endforelse
    </ul>

    @if ($canEdit)
        <form wire:submit="add" class="flex gap-2">
            <x-text-input wire:model="keyword" class="block w-full" :placeholder="__('businesses.keyword_placeholder')" />
            <x-secondary-button type="submit">{{ __('common.add') }}</x-secondary-button>
        </form>
        @error('keyword') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
        @if ($limitError) <p class="mt-2 text-sm text-red-600">{{ $limitError }}</p> @endif
    @endif
</div>
