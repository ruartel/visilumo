{{-- Findings list. Expects $findings, $business. --}}
@php
    $sev = ['danger' => 'bg-red-50 text-red-700', 'warning' => 'bg-gold-50 text-gold-700', 'gray' => 'bg-gray-100 text-gray-600'];
@endphp
<ul class="divide-y divide-gray-100">
    @forelse ($findings as $finding)
        <li class="py-3" wire:key="finding-{{ $finding->id }}">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded px-2 py-0.5 text-xs font-medium {{ $sev[$finding->severity->color()] }}">{{ $finding->severity->label() }}</span>
                        <span class="text-xs text-gray-400">{{ __('findings.categories.'.$finding->category) }} · {{ $finding->effort->label() }}</span>
                    </div>
                    <p class="mt-1 font-medium text-gray-800">{{ $finding->title() }}</p>
                    <p class="text-sm text-gray-600">{{ $finding->description() }}</p>
                    <p class="mt-1 text-sm text-navy"><span class="font-medium">{{ __('findings.action') }}:</span> {{ $finding->action() }}</p>
                    @if ($missing = $finding->missingFields())
                        <p class="mt-1 text-sm text-red-700"><span class="font-medium">{{ __('findings.missing') }}:</span> {{ implode(', ', $missing) }}</p>
                    @endif
                    @includeWhen($finding->steps() !== [], 'businesses._finding_help')
                    @if ($finding->fixUrl() && auth()->user()->can('update', $business))
                        <a href="{{ $finding->fixUrl() }}" class="mt-1 inline-block text-sm font-semibold text-navy-600 hover:underline">{{ __('findings.fix_here') }}</a>
                    @elseif ($finding->detailsUrl())
                        <a href="{{ $finding->detailsUrl() }}" class="mt-1 inline-block text-sm text-navy-600 hover:underline">{{ __('scans.see_details') }}</a>
                    @endif
                    @if ($finding->evidence)
                        <details class="mt-1 text-xs text-gray-500">
                            <summary class="cursor-pointer">{{ __('findings.evidence') }}</summary>
                            <ul class="mt-1 space-y-0.5" dir="ltr">
                                @foreach ($finding->evidence as $e)
                                    <li class="text-start">{{ $e['metric'] }}: {{ is_bool($e['value']) ? ($e['value'] ? 'true' : 'false') : ($e['value'] ?? '—') }} · {{ $e['availability'] }} · {{ $e['provider'] ?? '—' }}</li>
                                @endforeach
                            </ul>
                        </details>
                    @endif
                </div>
                @can('update', $business)
                    <div class="flex gap-2 text-xs">
                        @if ($finding->status->value === 'open')
                            <form method="POST" action="{{ route('businesses.findings.update', [$business, $finding]) }}">@csrf @method('PUT')<input type="hidden" name="status" value="resolved"><button class="text-teal-700 hover:underline">{{ __('findings.mark_resolved') }}</button></form>
                            <form method="POST" action="{{ route('businesses.findings.update', [$business, $finding]) }}">@csrf @method('PUT')<input type="hidden" name="status" value="dismissed"><button class="text-gray-500 hover:underline">{{ __('findings.dismiss') }}</button></form>
                        @else
                            <span class="text-gray-400">{{ $finding->status->label() }}</span>
                            <form method="POST" action="{{ route('businesses.findings.update', [$business, $finding]) }}">@csrf @method('PUT')<input type="hidden" name="status" value="open"><button class="text-navy-600 hover:underline">{{ __('findings.reopen') }}</button></form>
                        @endif
                    </div>
                @endcan
            </div>
        </li>
    @empty
        <li class="py-3 text-sm text-gray-500">{{ __('findings.none') }}</li>
    @endforelse
</ul>
