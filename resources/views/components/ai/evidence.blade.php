{{-- Evidence ids an AI statement cites, with readable labels from the frozen context when available. --}}
@props(['ids' => [], 'labels' => []])
@if (! empty($ids))
    <div {{ $attributes->merge(['class' => 'mt-1 flex flex-wrap gap-1']) }}>
        @foreach (array_slice((array) $ids, 0, 6) as $id)
            <span class="inline-block rounded bg-gray-50 px-1.5 py-0.5 text-[11px] text-gray-500 ring-1 ring-gray-200" title="{{ $id }}">{{ \Illuminate\Support\Str::limit($labels[$id]['label'] ?? $id, 40) }}</span>
        @endforeach
    </div>
@endif
