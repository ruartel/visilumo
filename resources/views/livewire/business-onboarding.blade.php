@php
    $input = 'block w-full rounded-md border-gray-300 shadow-sm focus:border-navy-500 focus:ring-navy-500 text-sm';
    $label = 'block text-sm font-medium text-gray-700 mb-1';
    $steps = [1 => 'information', 2 => 'discover', 3 => 'confirm', 4 => 'keywords', 5 => 'start'];
@endphp
<div class="space-y-6">
    {{-- Stepper --}}
    <ol class="grid grid-cols-5 gap-2" aria-label="{{ __('onboarding.progress') }}">
        @foreach ($steps as $number => $key)
            <li>
                <button type="button" wire:click="goTo({{ $number }})" @disabled($number > $maxStep)
                    class="w-full text-start rounded-md border px-3 py-2 text-xs sm:text-sm transition
                        {{ $step === $number ? 'border-navy bg-navy text-white' : ($number <= $maxStep ? 'border-navy-200 bg-white text-navy hover:bg-navy-50' : 'border-gray-200 bg-white text-gray-400 cursor-not-allowed') }}"
                    @if ($step === $number) aria-current="step" @endif>
                    <span class="block font-semibold">{{ $number }}</span>
                    <span class="hidden sm:block">{{ __('onboarding.steps.'.$key) }}</span>
                </button>
            </li>
        @endforeach
    </ol>

    @if ($errorMessage)
        <div class="rounded-md bg-red-50 p-3 text-sm text-red-700" role="alert">{{ $errorMessage }}</div>
    @endif

    <div class="bg-white shadow-sm rounded-lg p-6">
        {{-- STEP 1: business information --}}
        @if ($step === 1)
            <h3 class="font-semibold text-navy text-lg mb-1">{{ __('onboarding.steps.information') }}</h3>
            <p class="text-sm text-gray-500 mb-6">{{ __('onboarding.information_help') }}</p>
            <form wire:submit="saveInformation" class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="ob-name" class="{{ $label }}">{{ __('onboarding.fields.name') }} *</label>
                    <input id="ob-name" type="text" wire:model="name" class="{{ $input }}" required>
                    @error('name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="ob-alt" class="{{ $label }}">{{ __('onboarding.fields.alternative_names') }}</label>
                    <input id="ob-alt" type="text" wire:model="alternative_names" class="{{ $input }}" placeholder="{{ __('onboarding.comma_separated') }}">
                    @error('alternative_names') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="ob-category" class="{{ $label }}">{{ __('onboarding.fields.category') }} *</label>
                    <input id="ob-category" type="text" wire:model="category" class="{{ $input }}" placeholder="{{ __('onboarding.category_placeholder') }}" required>
                    @error('category') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="ob-locale" class="{{ $label }}">{{ __('onboarding.fields.locale') }}</label>
                    <select id="ob-locale" wire:model="locale" class="{{ $input }}">
                        @foreach ($locales as $l)
                            <option value="{{ $l->value }}">{{ $l->nativeName() }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-2 border-t pt-4">
                    <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" wire:model.live="has_physical_location" class="rounded border-gray-300 text-navy focus:ring-navy-500">
                        {{ __('onboarding.fields.has_physical_location') }}
                    </label>
                </div>
                <div>
                    <label for="ob-country" class="{{ $label }}">{{ __('onboarding.fields.country') }}</label>
                    <select id="ob-country" wire:model="country_code" class="{{ $input }}">
                        @foreach (['IL', 'US', 'GB', 'DE', 'FR'] as $code)
                            <option value="{{ $code }}">{{ __('onboarding.countries.'.$code) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="ob-city" class="{{ $label }}">{{ __('onboarding.fields.city') }}{{ $has_physical_location ? ' *' : '' }}</label>
                    <input id="ob-city" type="text" wire:model="city" class="{{ $input }}">
                    @error('city') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                @if ($has_physical_location)
                    <div class="sm:col-span-2">
                        <label for="ob-address" class="{{ $label }}">{{ __('onboarding.fields.address_line') }}</label>
                        <input id="ob-address" type="text" wire:model="address_line" class="{{ $input }}">
                        @error('address_line') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                @endif
                <div class="sm:col-span-2">
                    <label for="ob-areas" class="{{ $label }}">{{ __('onboarding.fields.service_areas') }}{{ $has_physical_location ? '' : ' *' }}</label>
                    <input id="ob-areas" type="text" wire:model="service_areas" class="{{ $input }}" placeholder="{{ __('onboarding.comma_separated') }}">
                    @error('service_areas') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="ob-services" class="{{ $label }}">{{ __('onboarding.fields.services') }}</label>
                    <input id="ob-services" type="text" wire:model="services" class="{{ $input }}" placeholder="{{ __('onboarding.comma_separated') }}">
                    @error('services') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div class="sm:col-span-2 border-t pt-4">
                    <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" wire:model.live="has_website" class="rounded border-gray-300 text-navy focus:ring-navy-500">
                        {{ __('onboarding.fields.has_website') }}
                    </label>
                </div>
                @if ($has_website)
                    <div>
                        <label for="ob-website" class="{{ $label }}">{{ __('onboarding.fields.website_url') }} *</label>
                        <input id="ob-website" type="text" dir="ltr" wire:model="website_url" class="{{ $input }}" placeholder="https://">
                        @error('website_url') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                @endif
                <div>
                    <label for="ob-phone" class="{{ $label }}">{{ __('onboarding.fields.phone') }}</label>
                    <input id="ob-phone" type="tel" dir="ltr" wire:model="phone" class="{{ $input }}">
                    @error('phone') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <details class="sm:col-span-2 border-t pt-4">
                    <summary class="cursor-pointer text-sm font-medium text-navy">{{ __('onboarding.fields.social_links') }}</summary>
                    <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        @foreach (\App\Livewire\BusinessOnboarding::SOCIAL_PLATFORMS as $platform)
                            <div>
                                <label for="ob-social-{{ $platform }}" class="{{ $label }}">{{ __('onboarding.social.'.$platform) }}</label>
                                <input id="ob-social-{{ $platform }}" type="text" dir="ltr" wire:model="social_links.{{ $platform }}" class="{{ $input }}" placeholder="https://">
                                @error('social_links.'.$platform) <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                            </div>
                        @endforeach
                    </div>
                </details>

                <div class="sm:col-span-2 flex justify-end">
                    <x-primary-button wire:loading.attr="disabled">{{ __('onboarding.next') }}</x-primary-button>
                </div>
            </form>
        @endif

        {{-- STEP 2: discover --}}
        @if ($step === 2)
            <h3 class="font-semibold text-navy text-lg mb-1">{{ __('onboarding.steps.discover') }}</h3>
            <p class="text-sm text-gray-500 mb-4">{{ __('onboarding.discovery.help') }}</p>

            @if ($demoListings)
                <p class="mb-4 rounded-md bg-purple-50 p-3 text-sm text-purple-700" role="status">{{ __('onboarding.discovery.demo') }}</p>
            @endif

            <form wire:submit="searchListing" class="mb-4 rounded-lg border border-gray-200 bg-gray-50 p-4">
                <label for="ob-listing-query" class="{{ $label }}">{{ __('onboarding.discovery.query_label') }}</label>
                <div class="flex flex-col gap-2 sm:flex-row">
                    <input id="ob-listing-query" type="text" dir="auto" wire:model="listingQuery" class="{{ $input }}" placeholder="{{ __('onboarding.discovery.query_placeholder') }}" aria-describedby="ob-listing-help">
                    <x-primary-button wire:loading.attr="disabled" class="justify-center whitespace-nowrap">
                        <span wire:loading.remove wire:target="searchListing">{{ __('onboarding.discovery.query_button') }}</span>
                        <span wire:loading wire:target="searchListing">{{ __('onboarding.discovery.searching') }}</span>
                    </x-primary-button>
                </div>
                @error('listingQuery') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                <p id="ob-listing-help" class="mt-2 text-xs text-gray-500">{{ __('onboarding.discovery.query_help') }}</p>
            </form>

            @if (! $discovered)
                <x-primary-button type="button" wire:click="discover" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="discover">{{ __('onboarding.discovery.search') }}</span>
                    <span wire:loading wire:target="discover">{{ __('onboarding.discovery.searching') }}</span>
                </x-primary-button>
            @endif

            @if ($discoveryError)
                <div class="mt-4 rounded-md bg-gold-50 p-3 text-sm text-gold-700" role="status">{{ $discoveryError }}</div>
            @endif

            @if ($discovered)
                @if ($ambiguous)
                    <div class="mb-4 rounded-md bg-gold-50 p-3 text-sm text-gold-700" role="status">{{ __('onboarding.discovery.ambiguous') }}</div>
                @endif

                <ul class="space-y-3">
                    @forelse ($candidates as $candidate)
                        <li wire:key="cand-{{ $candidate->id }}" class="rounded-lg border {{ $candidate->is_selected ? 'border-growth ring-1 ring-growth' : 'border-gray-200' }} p-4">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="font-semibold text-gray-900">{{ $candidate->name }}</div>
                                    <dl class="mt-1 grid grid-cols-1 gap-x-6 gap-y-1 text-sm text-gray-600 sm:grid-cols-2">
                                        <div><dt class="inline text-gray-400">{{ __('onboarding.fields.address_line') }}:</dt> <dd class="inline">{{ $candidate->address ?? __('common.not_available') }}</dd></div>
                                        <div><dt class="inline text-gray-400">{{ __('onboarding.fields.phone') }}:</dt> <dd class="inline" dir="ltr">{{ $candidate->phone ?? __('common.not_available') }}</dd></div>
                                        <div><dt class="inline text-gray-400">{{ __('onboarding.fields.website_url') }}:</dt> <dd class="inline break-all" dir="ltr">{{ $candidate->website_url ?? __('common.not_available') }}</dd></div>
                                        <div><dt class="inline text-gray-400">{{ __('onboarding.fields.category') }}:</dt> <dd class="inline">{{ $candidate->category ?? __('common.not_available') }}</dd></div>
                                        <div><dt class="inline text-gray-400">{{ __('onboarding.discovery.rating') }}:</dt> <dd class="inline">{{ $candidate->rating !== null ? number_format($candidate->rating, 1).' ★' : __('common.not_available') }} · {{ $candidate->review_count !== null ? trans_choice('onboarding.discovery.reviews', $candidate->review_count, ['count' => $candidate->review_count]) : __('common.not_available') }}</dd></div>
                                        <div><dt class="inline text-gray-400">{{ __('onboarding.discovery.provider_id') }}:</dt> <dd class="inline text-xs" dir="ltr">{{ $candidate->provider === 'google_places' ? 'Google' : $candidate->provider }} · {{ \Illuminate\Support\Str::limit($candidate->provider_id, 32) }}</dd></div>
                                        @if ($candidate->provider === 'google_places')
                                            <div><a href="https://www.google.com/maps/search/?{{ http_build_query(['api' => 1, 'query' => $candidate->name, 'query_place_id' => $candidate->provider_id]) }}" target="_blank" rel="noopener noreferrer" class="text-navy-600 underline">{{ __('onboarding.discovery.view_on_maps') }}</a></div>
                                        @endif
                                    </dl>
                                    <x-provenance :value="$candidate->provenance" class="mt-2" />
                                </div>
                                <div class="text-end shrink-0">
                                    <div class="text-2xl font-bold {{ ['high' => 'text-growth', 'medium' => 'text-gold-600', 'low' => 'text-gray-400'][$candidate->confidence_band] }}">{{ $candidate->confidence }}%</div>
                                    <div class="text-xs text-gray-500">{{ __('onboarding.discovery.band.'.$candidate->confidence_band) }}</div>
                                </div>
                            </div>
                            <details class="mt-3 text-sm">
                                <summary class="cursor-pointer text-navy-600">{{ __('onboarding.discovery.why') }}</summary>
                                <ul class="mt-2 space-y-1">
                                    @foreach ($candidate->match_breakdown['signals'] ?? [] as $signal)
                                        <li class="flex justify-between gap-4 text-gray-600">
                                            <span>{{ __('onboarding.discovery.signals.'.$signal['key']) }}: {{ __('onboarding.discovery.outcomes.'.$signal['outcome']) }}</span>
                                            <span class="tabular-nums">{{ $signal['points'] }}/{{ $signal['weight'] }}</span>
                                        </li>
                                    @endforeach
                                    @if ($candidate->match_breakdown['name_only'] ?? false)
                                        <li class="text-gold-700">{{ __('onboarding.discovery.name_only') }}</li>
                                    @endif
                                </ul>
                            </details>
                            <div class="mt-3">
                                <x-secondary-button wire:click="selectCandidate({{ $candidate->id }})">{{ __('onboarding.discovery.this_is_mine') }}</x-secondary-button>
                            </div>
                        </li>
                    @empty
                        {{-- A failed search is not "no listings found". --}}
                        @unless ($discoveryError)
                            <li class="text-sm text-gray-500">{{ $manualSearch ? __('onboarding.discovery.none') : __('onboarding.discovery.none_automatic') }}</li>
                        @endunless
                    @endforelse
                </ul>
                <p class="mt-4 text-xs text-gray-500">{{ __('onboarding.discovery.ownership_note') }}</p>
            @endif

            <div class="mt-6 flex flex-wrap justify-between gap-3 border-t pt-4">
                <x-secondary-button wire:click="goTo(1)">{{ __('onboarding.back') }}</x-secondary-button>
                <div class="flex gap-3">
                    @if ($discovered)
                        <x-secondary-button wire:click="discover">{{ __('onboarding.discovery.search_again') }}</x-secondary-button>
                    @endif
                    <x-secondary-button wire:click="continueWithoutListing">{{ __('onboarding.discovery.continue_manually') }}</x-secondary-button>
                </div>
            </div>
        @endif

        {{-- STEP 3: confirm --}}
        @if ($step === 3)
            <h3 class="font-semibold text-navy text-lg mb-1">{{ __('onboarding.steps.confirm') }}</h3>
            <p class="text-sm text-gray-500 mb-4">{{ $selected ? __('onboarding.confirm.help_with_listing') : __('onboarding.confirm.help_manual') }}</p>
            <form wire:submit="confirmInformation">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="text-gray-500">
                                <th class="py-2 pe-4 text-start font-medium">{{ __('onboarding.confirm.field') }}</th>
                                <th class="py-2 pe-4 text-start font-medium">{{ __('onboarding.confirm.your_value') }}</th>
                                @if ($selected)<th class="py-2 text-start font-medium">{{ __('onboarding.confirm.listing_value') }}</th>@endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach (\App\Modules\Discovery\OnboardingService::CONFIRMABLE_FIELDS as $field)
                                <tr wire:key="confirm-{{ $field }}">
                                    <td class="py-3 pe-4 align-top font-medium text-gray-700">{{ __('onboarding.fields.'.$field) }}</td>
                                    <td class="py-3 pe-4 align-top">
                                        <label class="flex items-start gap-2">
                                            @if ($selected)
                                                <input type="radio" value="user" wire:model="choices.{{ $field }}" class="mt-2 text-navy focus:ring-navy-500">
                                            @endif
                                            <span class="w-full">
                                                <input type="text" wire:model="confirm.{{ $field }}" class="{{ $input }}" @if (in_array($field, ['phone', 'website_url'])) dir="ltr" @endif>
                                                <span class="mt-1 inline-block rounded bg-navy-50 px-2 py-0.5 text-xs text-navy">{{ __('onboarding.confirm.source_user') }}</span>
                                            </span>
                                        </label>
                                        @error('confirm.'.$field) <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                    </td>
                                    @if ($selected)
                                        <td class="py-3 align-top">
                                            @if (filled($providerValues[$field] ?? null))
                                                <label class="flex items-start gap-2">
                                                    <input type="radio" value="provider" wire:model="choices.{{ $field }}" class="mt-1 text-navy focus:ring-navy-500">
                                                    <span>
                                                        <span class="block break-all" @if (in_array($field, ['phone', 'website_url'])) dir="ltr" @endif>{{ $providerValues[$field] }}</span>
                                                        <span class="mt-1 inline-block rounded bg-gold-50 px-2 py-0.5 text-xs text-gold-700">{{ __('onboarding.confirm.source_provider', ['provider' => $selected->provider]) }}</span>
                                                    </span>
                                                </label>
                                            @else
                                                <span class="text-gray-400">{{ __('common.not_available') }}</span>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($selected)
                    <div class="mt-4 flex items-center gap-2 text-sm text-gray-600">
                        <x-provenance :value="$selected->provenance" />
                        <span>{{ __('onboarding.confirm.ownership', ['status' => $business->ownership_status->label()]) }}</span>
                    </div>
                @endif
                <div class="mt-6 flex justify-between border-t pt-4">
                    <x-secondary-button wire:click="goTo(2)">{{ __('onboarding.back') }}</x-secondary-button>
                    <x-primary-button>{{ __('onboarding.next') }}</x-primary-button>
                </div>
            </form>
        @endif

        {{-- STEP 4: keywords --}}
        @if ($step === 4)
            <h3 class="font-semibold text-navy text-lg mb-1">{{ __('onboarding.steps.keywords') }}</h3>
            <p class="text-sm text-gray-500 mb-1">{{ __('onboarding.keywords.help') }}</p>
            <p class="text-sm mb-4 {{ $keywordLimit !== null && count($keywords) > $keywordLimit ? 'text-red-600 font-medium' : 'text-gray-500' }}">
                {{ __('onboarding.keywords.usage', ['count' => count($keywords), 'limit' => $keywordLimit ?? '∞']) }}
            </p>
            <ul class="flex flex-wrap gap-2 mb-4">
                @forelse ($keywords as $index => $keyword)
                    <li wire:key="kw-{{ $index }}-{{ md5($keyword) }}" class="inline-flex items-center gap-1 rounded-full bg-navy-50 px-3 py-1 text-sm text-navy">
                        <span>{{ $keyword }}</span>
                        <button type="button" wire:click="removeKeyword({{ $index }})" class="text-navy-300 hover:text-red-600" aria-label="{{ __('common.remove') }}">&times;</button>
                    </li>
                @empty
                    <li class="text-sm text-gray-500">{{ __('businesses.no_keywords') }}</li>
                @endforelse
            </ul>
            <form wire:submit="addKeyword" class="flex gap-2">
                <input type="text" wire:model="newKeyword" class="{{ $input }}" placeholder="{{ __('businesses.keyword_placeholder') }}">
                <x-secondary-button type="submit">{{ __('common.add') }}</x-secondary-button>
            </form>
            @error('newKeyword') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
            @error('keywords') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
            <div class="mt-6 flex justify-between border-t pt-4">
                <x-secondary-button wire:click="goTo(3)">{{ __('onboarding.back') }}</x-secondary-button>
                <x-primary-button type="button" wire:click="saveKeywords">{{ __('onboarding.next') }}</x-primary-button>
            </div>
        @endif

        {{-- STEP 5: start --}}
        @if ($step === 5)
            <h3 class="font-semibold text-navy text-lg mb-1">{{ __('onboarding.steps.start') }}</h3>
            <p class="text-sm text-gray-500 mb-4">{{ __('onboarding.start.help') }}</p>
            <ul class="mb-6 space-y-1 text-sm text-gray-700 list-disc ps-5">
                @foreach (\App\Enums\ScanStepKey::forType(\App\Enums\ScanType::Initial) as $stepKey)
                    <li>{{ $stepKey->label() }}</li>
                @endforeach
            </ul>
            @if (config('visilumo.providers.search') === 'fake')
                <p class="mb-4 rounded-md bg-navy-50 p-3 text-sm text-navy">{{ __('scans.simulated_notice') }}</p>
            @endif
            <div class="flex justify-between border-t pt-4">
                <x-secondary-button wire:click="goTo(4)">{{ __('onboarding.back') }}</x-secondary-button>
                @if ($canRunScan)
                    <button type="button" wire:click="startScan" wire:loading.attr="disabled" class="inline-flex items-center rounded-md bg-gold px-5 py-2 text-sm font-semibold text-navy hover:bg-gold-400 disabled:opacity-50">
                        {{ __('onboarding.start.button') }}
                    </button>
                @else
                    <p class="text-sm text-gray-500">{{ __('scans.no_permission') }}</p>
                @endif
            </div>
        @endif
    </div>
</div>
