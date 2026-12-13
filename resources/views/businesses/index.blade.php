<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('businesses.title') }}</h2>
            @can('create', App\Models\Business::class)
                <div class="flex items-center gap-3">
                    <a href="{{ route('businesses.create') }}" class="text-sm text-navy-600 hover:underline">{{ __('businesses.add_quick') }}</a>
                    <a href="{{ route('businesses.onboarding.create') }}" class="inline-flex items-center rounded-md bg-navy px-4 py-2 text-sm font-semibold text-white hover:bg-navy-600">{{ __('businesses.add') }}</a>
                </div>
            @endcan
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 px-4">
        <p class="mb-4 text-sm text-gray-500">{{ __('businesses.usage', ['count' => $businesses->total(), 'limit' => $limit ?? '∞']) }}</p>
        <div class="bg-white shadow-sm rounded-lg overflow-hidden">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-start text-xs font-medium uppercase text-gray-500">{{ __('businesses.fields.name') }}</th>
                        <th class="hidden md:table-cell px-6 py-3 text-start text-xs font-medium uppercase text-gray-500">{{ __('businesses.fields.city') }}</th>
                        <th class="hidden md:table-cell px-6 py-3 text-start text-xs font-medium uppercase text-gray-500">{{ __('businesses.keywords') }}</th>
                        <th class="px-6 py-3 text-start text-xs font-medium uppercase text-gray-500">{{ __('businesses.fields.status') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($businesses as $business)
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4">
                                <a href="{{ route('businesses.show', $business) }}" class="font-medium text-navy-700 hover:underline">{{ $business->name }}</a>
                                <div class="text-sm text-gray-500">{{ $business->category }}</div>
                                @if ($business->isOnboarding())
                                    <a href="{{ route('businesses.onboarding.edit', $business) }}" class="text-xs font-medium text-gold-700 hover:underline">{{ __('businesses.continue_setup') }}</a>
                                @endif
                            </td>
                            <td class="hidden md:table-cell px-6 py-4 text-sm text-gray-700">{{ $business->primaryLocation?->city }}</td>
                            <td class="hidden md:table-cell px-6 py-4 text-sm text-gray-700">{{ $business->keywords_count }}</td>
                            <td class="px-6 py-4 text-sm"><span class="rounded-full bg-gray-100 px-2 py-1 text-xs">{{ $business->status->label() }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-6 py-10 text-center text-gray-500">{{ __('businesses.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $businesses->links() }}</div>
    </div>
</x-app-layout>
