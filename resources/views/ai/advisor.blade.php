<x-app-layout>
    @include('businesses._header', ['title' => __('advisor.title'), 'scan' => null])
    @include('businesses._nav', ['active' => 'advisor'])

    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 px-4 grid grid-cols-1 gap-6 lg:grid-cols-4">
        <div class="bg-white shadow-sm rounded-lg p-4 h-fit">
            <a href="{{ route('businesses.advisor.index', $business) }}" class="block mb-2 text-sm font-semibold text-navy hover:underline">+ {{ __('advisor.new') }}</a>
            @foreach ($conversations as $c)
                <a href="{{ route('businesses.advisor.index', [$business, 'conversation' => $c->id]) }}" @class(['block truncate py-1 text-sm hover:underline', 'font-semibold text-navy' => $current && $current->id === $c->id, 'text-gray-600' => ! $current || $current->id !== $c->id])>{{ $c->title }}</a>
            @endforeach
        </div>
        <div class="lg:col-span-3 space-y-4">
            <p class="rounded-md bg-navy-50 p-3 text-sm text-navy">{{ __('advisor.read_only') }}</p>
            <div class="bg-white shadow-sm rounded-lg p-6 space-y-4">
                @forelse ($messages as $m)
                    @if ($m->role === 'user')
                        <div class="ms-auto max-w-[85%] rounded-lg bg-navy-50 p-3 text-sm text-navy" dir="auto">{{ $m->content }}</div>
                    @elseif ($m->status === 'failed')
                        <div class="max-w-[85%] rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ __('advisor.failed') }}</div>
                    @else
                        <div class="max-w-[85%] rounded-lg bg-gray-50 p-3">
                            <x-ai.text :text="$m->content" />
                            @if ($m->insufficient_data)<p class="mt-2 text-xs text-gold-700">{{ __('advisor.insufficient') }}</p>@endif
                            @if (! empty($m->evidence_ids))<p class="mt-1 text-[11px] text-gray-400">{{ __('advisor.based_on', ['count' => count($m->evidence_ids)]) }}</p>@endif
                        </div>
                    @endif
                @empty
                    <div>
                        <p class="text-sm text-gray-600 mb-3">{{ __('advisor.intro') }}</p>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($suggested as $q)
                                <button type="button" class="rounded-full border border-gray-200 px-3 py-1 text-sm text-gray-700 hover:bg-gray-50" onclick="document.getElementById('question').value = this.innerText">{{ $q }}</button>
                            @endforeach
                        </div>
                    </div>
                @endforelse
            </div>
            @can('useAi', $business)
                <form method="POST" action="{{ route('businesses.advisor.store', $business) }}" class="bg-white shadow-sm rounded-lg p-4 flex gap-2">
                    @csrf
                    @if ($current)<input type="hidden" name="conversation_id" value="{{ $current->id }}">@endif
                    <textarea id="question" name="question" rows="2" maxlength="{{ config('visilumo.ai.advisor.max_question_chars', 1000) }}" required placeholder="{{ __('advisor.placeholder') }}" class="flex-1 rounded-md border-gray-300 text-sm" dir="auto">{{ old('question') }}</textarea>
                    <x-primary-button>{{ __('advisor.ask') }}</x-primary-button>
                </form>
                <x-input-error :messages="$errors->get('question')" />
            @endcan
            <p class="text-xs text-gray-400">{{ __('ai.disclaimer') }}</p>
        </div>
    </div>
</x-app-layout>
