<x-app-layout>
    @include('businesses._header', ['title' => __('ai.goals.title'), 'scan' => null])
    @include('businesses._nav', ['active' => 'goals'])

    @php
        $current = $goals->mapWithKeys(fn ($g) => [$g->goal->value => $g->priority]);
        $pref = $preference;
        $editable = auth()->user()->can('update', $business);
    @endphp
    <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 px-4">
        <form method="POST" action="{{ route('businesses.goals.update', $business) }}" class="bg-white shadow-sm rounded-lg p-6 space-y-6">
            @csrf @method('PUT')
            <p class="text-sm text-gray-600">{{ __('ai.goals.intro') }}</p>
            <fieldset @disabled(! $editable)>
                <legend class="font-semibold text-navy mb-2">{{ __('ai.goals.goals') }}</legend>
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                    @foreach ($goalTypes as $goal)
                        <label class="flex items-center justify-between gap-3 rounded border border-gray-100 p-2 text-sm">
                            <span>{{ $goal->label() }}</span>
                            <select name="goals[{{ $goal->value }}]" class="rounded-md border-gray-300 text-xs">
                                <option value="0">{{ __('ai.goals.not_relevant') }}</option>
                                @foreach ([1, 2, 3] as $p)<option value="{{ $p }}" @selected(($current[$goal->value] ?? 0) == $p)>{{ __('ai.goals.priority.'.$p) }}</option>@endforeach
                            </select>
                        </label>
                    @endforeach
                </div>
                <x-input-error :messages="$errors->get('goals')" />
            </fieldset>
            <fieldset @disabled(! $editable) class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <legend class="font-semibold text-navy mb-2 sm:col-span-3">{{ __('ai.goals.preferences') }}</legend>
                @foreach (['budget_range' => \App\Modules\Businesses\BusinessGoalService::BUDGETS, 'weekly_time' => \App\Modules\Businesses\BusinessGoalService::WEEKLY_TIME, 'tech_level' => \App\Modules\Businesses\BusinessGoalService::TECH_LEVELS] as $field => $options)
                    <div><x-input-label :for="$field" :value="__('ai.goals.fields.'.$field)" />
                        <select id="{{ $field }}" name="{{ $field }}" class="mt-1 w-full rounded-md border-gray-300 text-sm">
                            <option value="">—</option>
                            @foreach ($options as $o)<option value="{{ $o }}" @selected(($pref?->{$field}) === $o)>{{ __('ai.goals.options.'.$field.'.'.$o) }}</option>@endforeach
                        </select></div>
                @endforeach
                <div class="sm:col-span-3"><span class="block text-sm font-medium text-gray-700">{{ __('ai.goals.fields.channels') }}</span>
                    <div class="mt-1 flex flex-wrap gap-3">
                        @foreach (\App\Modules\Businesses\BusinessGoalService::CHANNELS as $ch)
                            <label class="flex items-center gap-1 text-sm"><input type="checkbox" name="channels[]" value="{{ $ch }}" @checked(in_array($ch, (array) ($pref?->channels ?? []), true)) class="rounded border-gray-300">{{ __('ai.goals.options.channels.'.$ch) }}</label>
                        @endforeach
                    </div></div>
                <div class="sm:col-span-3"><x-input-label for="target_audience" :value="__('ai.goals.fields.target_audience')" />
                    <textarea id="target_audience" name="target_audience" rows="2" maxlength="500" class="mt-1 w-full rounded-md border-gray-300 text-sm">{{ $pref?->target_audience }}</textarea></div>
                <div class="sm:col-span-3 sm:grid sm:grid-cols-2 sm:gap-4">
                    <div><x-input-label for="main_services" :value="__('ai.goals.fields.main_services')" />
                        <textarea id="main_services" name="main_services" rows="3" class="mt-1 w-full rounded-md border-gray-300 text-sm">{{ implode("\n", (array) ($pref?->main_services ?? [])) }}</textarea></div>
                    <div><x-input-label for="growth_areas" :value="__('ai.goals.fields.growth_areas')" />
                        <textarea id="growth_areas" name="growth_areas" rows="3" class="mt-1 w-full rounded-md border-gray-300 text-sm">{{ implode("\n", (array) ($pref?->growth_areas ?? [])) }}</textarea></div>
                </div>
            </fieldset>
            @if ($editable)<x-primary-button>{{ __('ai.save') }}</x-primary-button>@endif
        </form>
    </div>
</x-app-layout>
