{{-- Renders untrusted AI text as safe Markdown: raw HTML is escaped and unsafe links (javascript:, data:) are dropped. --}}
@props(['text'])
<div {{ $attributes->merge(['class' => 'text-sm text-gray-700 space-y-2 [&_ul]:list-disc [&_ul]:ps-5 [&_ol]:list-decimal [&_ol]:ps-5 [&_a]:text-navy-600 [&_a]:underline [&_strong]:font-semibold']) }}>{!! \App\Modules\Ai\Support\SafeMarkdown::render((string) $text) !!}</div>
