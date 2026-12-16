<div>
    <ul class="divide-y divide-gray-100 mb-4">
        @forelse ($keywords as $keyword)
            <li wire:key="kw-{{ $keyword->id }}" class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                <div class="min-w-0">
                    <span @class(['font-medium', 'text-gray-900' => $keyword->is_active, 'text-gray-400 line-through' => ! $keyword->is_active])>{{ $keyword->keyword }}</span>
                    <span class="ms-2 text-xs text-gray-500">
                        {{ $keyword->intent?->label() }} · {{ __('search.devices.'.$keyword->device) }} · {{ __('keywords.priority.'.$keyword->priority) }}
                        · {{ $keyword->last_scanned_at ? __('keywords.last_checked', ['date' => $keyword->last_scanned_at->translatedFormat('j M Y')]) : __('keywords.never_checked') }}
                        @unless ($keyword->is_active) · {{ __('keywords.paused') }} @endunless
                    </span>
                </div>
                @if ($canEdit)
                    <div class="flex items-center gap-3 text-xs">
                        <button type="button" wire:click="toggle({{ $keyword->id }})" class="text-navy-600 hover:underline">{{ $keyword->is_active ? __('keywords.pause') : __('keywords.resume') }}</button>
                        <button type="button" wire:click="remove({{ $keyword->id }})" wire:confirm="{{ __('common.confirm') }}" class="text-red-600 hover:underline">{{ __('common.remove') }}</button>
                    </div>
                @endif
            </li>
        @empty
            <li class="py-2 text-sm text-gray-500">{{ __('businesses.no_keywords') }}</li>
        @endforelse
    </ul>

    @if ($canEdit)
        <form wire:submit="add" class="grid grid-cols-1 gap-2 sm:grid-cols-6">
            <x-text-input wire:model="keyword" class="block w-full sm:col-span-3" :placeholder="__('businesses.keyword_placeholder')" />
            <select wire:model="intent" class="rounded-md border-gray-300 text-sm" aria-label="{{ __('keywords.intent_label') }}">
                @foreach ($intents as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
            <select wire:model="device" class="rounded-md border-gray-300 text-sm" aria-label="{{ __('keywords.device_label') }}">
                <option value="mobile">{{ __('search.devices.mobile') }}</option>
                <option value="desktop">{{ __('search.devices.desktop') }}</option>
            </select>
            <div class="flex gap-2">
                <select wire:model="priority" class="flex-1 rounded-md border-gray-300 text-sm" aria-label="{{ __('keywords.priority_label') }}">
                    @foreach ([1, 2, 3] as $p)
                        <option value="{{ $p }}">{{ __('keywords.priority.'.$p) }}</option>
                    @endforeach
                </select>
                <x-secondary-button type="submit">{{ __('common.add') }}</x-secondary-button>
            </div>
        </form>
        @error('keyword') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
        @if ($limitError) <p class="mt-2 text-sm text-red-600">{{ $limitError }}</p> @endif
    @endif
    <p class="mt-3 text-xs text-gray-400">{{ __('keywords.no_volume') }}</p>
</div>
