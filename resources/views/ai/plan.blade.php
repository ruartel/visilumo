<x-app-layout>
    @include('businesses._header', ['title' => __('ai.plan.title'), 'scan' => null])
    @include('businesses._nav', ['active' => 'plan'])

    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 px-4 space-y-6">
        <div class="bg-white shadow-sm rounded-lg p-6 flex flex-wrap items-center justify-between gap-4">
            <div class="max-w-2xl">
                <p class="text-sm text-gray-600">{{ __('ai.plan.intro') }}</p>
                @if ($plan)<p class="mt-1 text-xs text-gray-400">{{ __('ai.plan.meta', ['version' => $plan->version, 'date' => $plan->generated_at?->translatedFormat('j M Y'), 'days' => $plan->horizon_days]) }}</p>@endif
            </div>
            @can('update', $business)
                @if ($horizon > 0)
                    <form method="POST" action="{{ route('businesses.plan.store', $business) }}">@csrf
                        <x-primary-button>{{ $plan ? __('ai.plan.regenerate') : __('ai.plan.generate') }}</x-primary-button></form>
                @else
                    <a href="{{ route('pricing') }}" class="text-sm font-semibold text-navy underline">{{ __('ai.plan.upgrade') }}</a>
                @endif
            @endcan
        </div>

        @if ($tasks->isEmpty())
            <div class="bg-white shadow-sm rounded-lg p-6 text-sm text-gray-500">{{ __('ai.plan.empty') }}</div>
        @endif

        @foreach (\App\Enums\TaskPhase::cases() as $phase)
            @if ($tasks->has($phase->value))
                <div class="bg-white shadow-sm rounded-lg p-6">
                    <h3 class="font-semibold text-navy mb-3">{{ $phase->label() }}</h3>
                    <ul class="divide-y divide-gray-100">
                        @foreach ($tasks[$phase->value] as $task)
                            <li class="py-3" x-data="{ open: false }">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <button type="button" @click="open = !open" @class(['text-start font-medium hover:underline', 'line-through text-gray-400' => in_array($task->status->value, ['completed', 'dismissed'], true), 'text-gray-900' => ! in_array($task->status->value, ['completed', 'dismissed'], true)])>{{ $task->title }}</button>
                                        <div class="text-xs text-gray-500">{{ $task->priority->label() }} · {{ __('ai.effort', ['level' => $task->effort->label()]) }}@if ($task->due_date) · {{ __('ai.plan.due', ['date' => $task->due_date->translatedFormat('j M Y')]) }}@endif
                                            @if ($task->verified_at) · <span class="text-teal-700">{{ __('ai.plan.verified') }}</span>@elseif ($task->completion_source === 'user') · <span class="text-gray-500">{{ __('ai.plan.user_completed') }}</span>@endif</div>
                                    </div>
                                    <span class="text-xs rounded bg-gray-100 px-2 py-0.5 text-gray-700">{{ $task->status->label() }}</span>
                                </div>
                                <div x-show="open" x-cloak class="mt-3 space-y-3 text-sm">
                                    @if ($task->description)<x-ai.text :text="$task->description" />@endif
                                    @if (! empty($task->steps))<ol class="list-decimal ps-5 text-gray-700">@foreach ($task->steps as $step)<li>{{ $step }}</li>@endforeach</ol>@endif
                                    @if ($task->verification_method)<div class="text-xs text-gray-500">{{ __('ai.recommendations.verify') }}: {{ __('ai.verification.'.$task->verification_method) }}</div>@endif
                                    @can('update', $business)
                                        <form method="POST" action="{{ route('businesses.tasks.update', [$business, $task]) }}" class="grid grid-cols-1 gap-2 sm:grid-cols-4">
                                            @csrf @method('PUT')
                                            <select name="status" class="rounded-md border-gray-300 text-sm">
                                                @foreach (\App\Enums\TaskStatus::cases() as $status)<option value="{{ $status->value }}" @selected($status === $task->status)>{{ $status->label() }}</option>@endforeach
                                            </select>
                                            <input type="date" name="due_date" value="{{ $task->due_date?->toDateString() }}" class="rounded-md border-gray-300 text-sm">
                                            <input name="notes" value="{{ $task->notes }}" maxlength="2000" placeholder="{{ __('ai.plan.notes') }}" class="rounded-md border-gray-300 text-sm">
                                            <x-primary-button>{{ __('ai.save') }}</x-primary-button>
                                        </form>
                                    @endcan
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        @endforeach
    </div>
</x-app-layout>
