@php($b = $business ?? null)
<div class="grid grid-cols-1 gap-6 sm:grid-cols-2">
    <div class="sm:col-span-2">
        <x-input-label for="name" :value="__('businesses.fields.name')" />
        <x-text-input id="name" name="name" class="mt-1 block w-full" :value="old('name', $b?->name)" required maxlength="160" />
        <x-input-error class="mt-2" :messages="$errors->get('name')" />
    </div>
    <div>
        <x-input-label for="category" :value="__('businesses.fields.category')" />
        <x-text-input id="category" name="category" class="mt-1 block w-full" :value="old('category', $b?->category)" maxlength="120" />
        <x-input-error class="mt-2" :messages="$errors->get('category')" />
    </div>
    <div>
        <x-input-label for="website_url" :value="__('businesses.fields.website_url')" />
        <x-text-input id="website_url" name="website_url" dir="ltr" class="mt-1 block w-full" :value="old('website_url', $b?->website_url)" placeholder="https://" />
        <x-input-error class="mt-2" :messages="$errors->get('website_url')" />
    </div>
    <div>
        <x-input-label for="phone" :value="__('businesses.fields.phone')" />
        <x-text-input id="phone" name="phone" type="tel" dir="ltr" class="mt-1 block w-full" :value="old('phone', $b?->phone)" />
        <x-input-error class="mt-2" :messages="$errors->get('phone')" />
    </div>
    <div>
        <x-input-label for="email" :value="__('businesses.fields.email')" />
        <x-text-input id="email" name="email" type="email" dir="ltr" class="mt-1 block w-full" :value="old('email', $b?->email)" />
        <x-input-error class="mt-2" :messages="$errors->get('email')" />
    </div>
    <div>
        <x-input-label for="city" :value="__('businesses.fields.city')" />
        <x-text-input id="city" name="city" class="mt-1 block w-full" :value="old('city', $b?->primaryLocation?->city)" required />
        <x-input-error class="mt-2" :messages="$errors->get('city')" />
    </div>
    <div>
        <x-input-label for="address_line" :value="__('businesses.fields.address_line')" />
        <x-text-input id="address_line" name="address_line" class="mt-1 block w-full" :value="old('address_line', $b?->primaryLocation?->address_line)" />
        <x-input-error class="mt-2" :messages="$errors->get('address_line')" />
    </div>
    <div>
        <x-input-label for="locale" :value="__('businesses.fields.locale')" />
        <select id="locale" name="locale" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
            @foreach ($locales as $locale)
                <option value="{{ $locale->value }}" @selected(old('locale', $b?->locale ?? app()->getLocale()) === $locale->value)>{{ $locale->nativeName() }}</option>
            @endforeach
        </select>
        <x-input-error class="mt-2" :messages="$errors->get('locale')" />
    </div>
    @if ($b)
        <div>
            <x-input-label for="status" :value="__('businesses.fields.status')" />
            <select id="status" name="status" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}" @selected(old('status', $b->status->value) === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
        </div>
    @endif
    <div class="sm:col-span-2">
        <x-input-label for="description" :value="__('businesses.fields.description')" />
        <textarea id="description" name="description" rows="3" maxlength="2000" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">{{ old('description', $b?->description) }}</textarea>
        <x-input-error class="mt-2" :messages="$errors->get('description')" />
    </div>
</div>
