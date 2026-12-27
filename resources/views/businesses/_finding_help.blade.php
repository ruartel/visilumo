{{-- "How to fix" popup of one finding (native dialog: focus trap and Esc included). Expects $finding, $business, $missing. --}}
<span x-data class="me-3 inline-block">
    <button type="button" x-on:click="$refs.help.open || $refs.help.showModal()" class="mt-1 text-sm font-semibold text-navy-600 underline hover:no-underline">{{ __('findings.how_to_fix') }}</button>
    <dialog x-ref="help" x-on:click.self="$el.close()" aria-labelledby="finding-help-{{ $finding->id }}" class="w-full max-w-lg rounded-lg p-0 text-start shadow-xl backdrop:bg-gray-500/75">
        <div class="space-y-4 p-6 text-sm text-gray-700">
            <h4 id="finding-help-{{ $finding->id }}" class="text-lg font-semibold text-navy">{{ $finding->title() }}</h4>
            <div>
                <p class="font-medium text-gray-800">{{ __('findings.meaning') }}</p>
                <p>{{ $finding->description() }}</p>
            </div>
            @if ($missing)
                <div>
                    <p class="font-medium text-gray-800">{{ __('findings.missing') }}</p>
                    <ul class="list-disc ps-5">@foreach ($missing as $field)<li>{{ $field }}</li>@endforeach</ul>
                </div>
            @endif
            <div>
                <p class="font-medium text-gray-800">{{ __('findings.action') }}</p>
                <ol class="list-decimal space-y-1 ps-5">@foreach ($finding->steps() as $step)<li>{{ $step }}</li>@endforeach</ol>
            </div>
            <div class="flex flex-wrap items-center gap-3 border-t pt-4">
                @if ($finding->fixUrl() && auth()->user()->can('update', $business))
                    <a href="{{ $finding->fixUrl() }}" class="inline-flex items-center rounded-md bg-navy px-4 py-2 font-semibold text-white hover:bg-navy-600">{{ __('findings.fix_here') }}</a>
                @endif
                @if ($google = $finding->googleLink())
                    <a href="{{ $google['url'] }}" target="_blank" rel="noopener noreferrer" class="font-medium text-navy-600 underline">{{ $google['label'] }}</a>
                @endif
                <button type="button" x-on:click="$refs.help.close()" class="ms-auto px-3 py-2 text-gray-600 hover:text-gray-900">{{ __('findings.close') }}</button>
            </div>
        </div>
    </dialog>
</span>
