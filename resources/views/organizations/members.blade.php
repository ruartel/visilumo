<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('organizations.team') }} · {{ $organization->name }}</h2>
    </x-slot>
    <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 px-4 space-y-6">
        <div class="bg-white shadow-sm rounded-lg divide-y divide-gray-100">
            @foreach ($members as $member)
                <div class="flex flex-wrap items-center justify-between gap-3 px-6 py-4">
                    <div>
                        <div class="font-medium text-gray-900">{{ $member->name }}</div>
                        <div class="text-sm text-gray-500" dir="ltr">{{ $member->email }}</div>
                    </div>
                    <div class="flex items-center gap-3">
                        @if ($canManage && $member->pivot->role !== \App\Enums\OrganizationRole::Owner)
                            <form method="POST" action="{{ route('organizations.members.update', [$organization, $member]) }}" class="flex items-center gap-2">
                                @csrf @method('PUT')
                                <select name="role" class="rounded-md border-gray-300 text-sm" onchange="this.form.submit()">
                                    @foreach ($roles as $role)
                                        <option value="{{ $role->value }}" @selected($member->pivot->role === $role)>{{ $role->label() }}</option>
                                    @endforeach
                                </select>
                            </form>
                            <form method="POST" action="{{ route('organizations.members.destroy', [$organization, $member]) }}">
                                @csrf @method('DELETE')
                                <button class="text-sm text-red-600 hover:underline">{{ __('common.remove') }}</button>
                            </form>
                        @else
                            <span class="rounded-full bg-gray-100 px-3 py-1 text-xs text-gray-700">{{ $member->pivot->role->label() }}</span>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        @if ($canManage)
            <form method="POST" action="{{ route('organizations.members.store', $organization) }}" class="bg-white shadow-sm rounded-lg p-6 space-y-4">
                @csrf
                <h3 class="font-semibold text-gray-800">{{ __('organizations.add_member') }}</h3>
                <p class="text-sm text-gray-500">{{ __('organizations.add_member_help') }}</p>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div class="sm:col-span-2">
                        <x-text-input name="email" type="email" dir="ltr" class="block w-full" :value="old('email')" :placeholder="__('organizations.fields.email')" required />
                        <x-input-error class="mt-2" :messages="$errors->get('email')" />
                    </div>
                    <select name="role" class="rounded-md border-gray-300">
                        @foreach ($roles as $role)
                            <option value="{{ $role->value }}">{{ $role->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <x-primary-button>{{ __('common.add') }}</x-primary-button>
            </form>
        @endif
    </div>
</x-app-layout>
