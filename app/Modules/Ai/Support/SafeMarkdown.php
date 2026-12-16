<?php

namespace App\Modules\Ai\Support;

use Illuminate\Support\Str;

/**
 * Markdown for model output. Model text is untrusted: HTML is escaped (never rendered), unsafe link
 * schemes are removed, every remaining link opens with rel="nofollow noopener noreferrer", and images
 * are not rendered (no tracking pixels).
 */
class SafeMarkdown
{
    public static function render(string $text): string
    {
        $text = mb_substr($text, 0, 20_000);
        // Images become plain links text; no remote image loading from model output.
        $text = preg_replace('/!\[([^\]]*)\]\([^)]*\)/u', '$1', $text) ?? '';
        $html = Str::markdown($text, [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 10,
        ]);

        return preg_replace_callback('/<a href="([^"]*)"/u', function ($m) {
            $url = html_entity_decode($m[1]);

            return SafeLink::isDisplayable($url)
                ? '<a href="'.e($url).'" target="_blank" rel="nofollow noopener noreferrer"'
                : '<a';
        }, $html) ?? '';
    }
}
