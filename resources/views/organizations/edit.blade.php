<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('organizations.settings') }}</h2>
    </x-slot>
    <div class="max-w-3xl mx-auto sm:px-6 lg:px-8 px-4 space-y-6">
        <form method="POST" action="{{ route('organizations.update', $organization) }}" class="bg-white shadow-sm rounded-lg p-6 space-y-4">
            @csrf
            @method('PUT')
            <div>
                <x-input-label for="name" :value="__('organizations.fields.name')" />
                <x-text-input id="name" name="name" class="mt-1 block w-full" :value="old('name', $organization->name)" required />
                <x-input-error class="mt-2" :messages="$errors->get('name')" />
            </div>
            <div>
                <x-input-label for="locale" :value="__('organizations.fields.locale')" />
                <select id="locale" name="locale" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                    @foreach (\App\Enums\AppLocale::cases() as $locale)
                        <option value="{{ $locale->value }}" @selected(old('locale', $organization->locale) === $locale->value)>{{ $locale->nativeName() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <x-input-label for="billing_email" :value="__('organizations.fields.billing_email')" />
                <x-text-input id="billing_email" name="billing_email" type="email" dir="ltr" class="mt-1 block w-full" :value="old('billing_email', $organization->billing_email)" />
                <x-input-error class="mt-2" :messages="$errors->get('billing_email')" />
            </div>
            <div>
                <x-input-label for="tax_id" :value="__('organizations.fields.tax_id')" />
                <x-text-input id="tax_id" name="tax_id" dir="ltr" class="mt-1 block w-full" :value="old('tax_id', $organization->tax_id)" />
                <x-input-error class="mt-2" :messages="$errors->get('tax_id')" />
            </div>
            <x-primary-button>{{ __('common.save') }}</x-primary-button>
        </form>

        <div class="bg-white shadow-sm rounded-lg p-6">
            <h3 class="font-semibold text-gray-800">{{ __('billing.plan') }}: {{ $plan->localizedName() }}</h3>
            <p class="mt-1 text-sm text-gray-500">{{ __('billing.manage_coming') }}</p>
            <a href="{{ route('pricing') }}" class="mt-2 inline-block text-sm text-indigo-600 hover:underline">{{ __('billing.view_plans') }}</a>
        </div>

        @can('delete', $organization)
            <form method="POST" action="{{ route('organizations.destroy', $organization) }}" class="bg-white shadow-sm rounded-lg p-6 space-y-3">
                @csrf
                @method('DELETE')
                <h3 class="font-semibold text-red-700">{{ __('organizations.delete') }}</h3>
                <p class="text-sm text-gray-600">{{ __('organizations.delete_help', ['name' => $organization->name]) }}</p>
                <x-text-input name="confirm_name" class="block w-full" required />
                <x-input-error :messages="$errors->get('confirm_name')" />
                <x-danger-button>{{ __('organizations.delete') }}</x-danger-button>
            </form>
        @endcan
    </div>
</x-app-layout>
