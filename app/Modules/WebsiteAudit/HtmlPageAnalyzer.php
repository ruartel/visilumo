<?php

namespace App\Modules\WebsiteAudit;

use App\Modules\Discovery\Support\Normalizer;
use App\Modules\Security\Http\SafeHttpFetcher;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Extracts SEO, technical and conversion signals from untrusted HTML without executing anything
 * (DOMDocument with network access disabled). Contact details are reduced to booleans and counts:
 * phone numbers and e-mail addresses found on pages are not stored.
 */
class HtmlPageAnalyzer
{
    private const SOCIAL = [
        'facebook' => 'facebook.com', 'instagram' => 'instagram.com', 'linkedin' => 'linkedin.com', 'tiktok' => 'tiktok.com',
        'youtube' => 'youtube.com', 'x' => 'x.com', 'twitter' => 'twitter.com', 'pinterest' => 'pinterest.com',
    ];

    private const CONTACT_WORDS = ['contact', 'צור קשר', 'צרו קשר', 'יצירת קשר', 'קשר'];

    private const CTA_WORDS = [
        'book', 'call', 'order', 'quote', 'get started', 'schedule', 'buy', 'contact us', 'appointment',
        'הזמ', 'קבע', 'קבעו', 'התקשר', 'התקשרו', 'צור קשר', 'צרו קשר', 'הצעת מחיר', 'לתיאום', 'השאר פרטים', 'השאירו פרטים', 'לרכישה', 'קנה',
    ];

    public function __construct(private readonly SafeHttpFetcher $urls) {}

    /** @return array<string, mixed> */
    public function analyze(string $html, string $url): array
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        // The XML declaration makes libxml treat the input as UTF-8; LIBXML_NONET forbids network access.
        $dom->loadHTML('<?xml encoding="UTF-8">'.mb_substr($html, 0, 3_000_000), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($dom);

        $host = Normalizer::domain($url);
        $isHttps = str_starts_with(strtolower($url), 'https://');

        $title = $this->text($xpath, '//title');
        $metaDescription = $this->attr($xpath, '//meta[translate(@name,"DESCRIPTION","description")="description"]', 'content');
        $robotsMeta = strtolower((string) $this->attr($xpath, '//meta[translate(@name,"ROBOTS","robots")="robots"]', 'content'));

        $headings = [];
        foreach ($xpath->query('//h1|//h2|//h3|//h4|//h5|//h6') ?: [] as $node) {
            $headings[] = (int) substr($node->nodeName, 1);
            if (count($headings) >= 200) {
                break;
            }
        }

        $images = 0;
        $missingAlt = 0;
        $mixed = [];
        foreach ($xpath->query('//img') ?: [] as $img) {
            /** @var DOMElement $img */
            $images++;
            if (trim($img->getAttribute('alt')) === '' && ! $img->hasAttribute('role')) {
                $missingAlt++;
            }
        }
        if ($isHttps) {
            foreach ($xpath->query('//img[@src]|//script[@src]|//iframe[@src]|//link[@rel="stylesheet"][@href]|//source[@src]|//video[@src]|//audio[@src]') ?: [] as $node) {
                /** @var DOMElement $node */
                $src = $node->getAttribute($node->hasAttribute('src') ? 'src' : 'href');
                if (str_starts_with(strtolower(trim($src)), 'http://')) {
                    $mixed[] = mb_substr($src, 0, 300);
                }
            }
        }

        $internal = [];
        $external = 0;
        $social = [];
        $tel = 0;
        $mailto = 0;
        $whatsapp = false;
        $contactLinks = [];
        $cta = 0;
        foreach ($xpath->query('//a[@href]') ?: [] as $a) {
            /** @var DOMElement $a */
            $href = trim($a->getAttribute('href'));
            $label = mb_strtolower(trim($a->textContent.' '.$a->getAttribute('title').' '.$a->getAttribute('aria-label')));
            $lower = strtolower($href);

            if (str_starts_with($lower, 'tel:')) {
                $tel++;
                $cta++;

                continue;
            }
            if (str_starts_with($lower, 'mailto:')) {
                $mailto++;

                continue;
            }
            if (str_contains($lower, 'wa.me/') || str_contains($lower, 'api.whatsapp.com') || str_starts_with($lower, 'whatsapp:')) {
                $whatsapp = true;
                $cta++;

                continue;
            }

            $absolute = $this->urls->absolute($href, $url);
            if ($absolute === null) {
                continue;
            }
            $linkHost = Normalizer::domain($absolute);
            if ($linkHost === $host) {
                $internal[] = preg_replace('/#.*$/', '', $absolute);
                if ($this->containsAny($label.' '.mb_strtolower($absolute), self::CONTACT_WORDS)) {
                    $contactLinks[] = $absolute;
                }
            } elseif ($linkHost) {
                $external++;
                foreach (self::SOCIAL as $network => $domain) {
                    if ($linkHost === $domain || str_ends_with($linkHost, '.'.$domain)) {
                        $social[] = $network;
                    }
                }
            }
            if ($this->containsAny($label, self::CTA_WORDS)) {
                $cta++;
            }
        }
        foreach ($xpath->query('//button|//input[@type="submit"]') ?: [] as $button) {
            /** @var DOMElement $button */
            if ($this->containsAny(mb_strtolower($button->textContent.' '.$button->getAttribute('value')), self::CTA_WORDS)) {
                $cta++;
            }
        }

        // Forms are detected, never submitted.
        $contactForm = false;
        foreach ($xpath->query('//form') ?: [] as $form) {
            $fields = $xpath->query('.//textarea|.//input[@type="email" or @type="tel" or contains(translate(@name,"EMAILPHON","emailphon"),"email") or contains(translate(@name,"EMAILPHON","emailphon"),"phone")]', $form);
            if ($fields && $fields->length > 0) {
                $contactForm = true;
                break;
            }
        }

        $structured = [];
        foreach ($xpath->query('//script[@type="application/ld+json"]') ?: [] as $script) {
            $json = json_decode(mb_substr($script->textContent, 0, 200_000), true);
            $this->collectTypes($json, $structured);
        }
        foreach ($xpath->query('//*[@itemtype]') ?: [] as $node) {
            /** @var DOMElement $node */
            $structured[] = basename(parse_url($node->getAttribute('itemtype'), PHP_URL_PATH) ?: '');
        }
        $structured = array_values(array_unique(array_filter(array_map(fn ($t) => mb_substr((string) $t, 0, 60), $structured))));

        $og = [];
        foreach ($xpath->query('//meta[starts-with(@property,"og:")]') ?: [] as $meta) {
            /** @var DOMElement $meta */
            if (trim($meta->getAttribute('content')) !== '') {
                $og[] = mb_substr($meta->getAttribute('property'), 0, 40);
            }
        }

        $bodyText = $this->text($xpath, '//body') ?? '';
        $hasAddress = in_array('PostalAddress', $structured, true)
            || ($xpath->query('//address')?->length ?? 0) > 0
            || (bool) preg_match('/(רחוב|רח\'|שד\'|שדרות)\s+\S+\s+\d+/u', $bodyText);
        $hasPhoneText = (bool) preg_match('/(?:\+972|0)(?:[23489]|5\d|7\d)[-\s]?\d{3}[-\s]?\d{4}/', $bodyText);
        $hasEmailText = (bool) preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $bodyText);

        return [
            'title' => $title !== null ? mb_substr($title, 0, 512) : null,
            'meta_description' => $metaDescription !== null ? mb_substr($metaDescription, 0, 1024) : null,
            'h1_count' => count(array_filter($headings, fn ($h) => $h === 1)),
            'headings' => $headings,
            'canonical' => ($c = $this->attr($xpath, '//link[translate(@rel,"CANONICAL","canonical")="canonical"]', 'href')) !== null ? $this->urls->absolute($c, $url) : null,
            'noindex' => str_contains($robotsMeta, 'noindex'),
            'lang' => ($lang = $this->attr($xpath, '/html', 'lang')) !== null ? mb_substr($lang, 0, 16) : null,
            'has_viewport' => $this->attr($xpath, '//meta[translate(@name,"VIEWPORT","viewport")="viewport"]', 'content') !== null,
            'images' => $images,
            'images_missing_alt' => $missingAlt,
            'mixed_content' => array_slice(array_values(array_unique($mixed)), 0, 10),
            'mixed_content_count' => count($mixed),
            'internal_links' => array_values(array_unique($internal)),
            'external_links' => $external,
            'social' => array_values(array_unique($social)),
            'tel_links' => $tel,
            'has_phone' => $tel > 0 || $hasPhoneText,
            'has_email' => $mailto > 0 || $hasEmailText,
            'whatsapp' => $whatsapp,
            'contact_links' => array_slice(array_values(array_unique($contactLinks)), 0, 5),
            'contact_form' => $contactForm,
            'cta_count' => $cta,
            'has_address' => $hasAddress,
            'structured_data' => $structured,
            'open_graph' => array_values(array_unique($og)),
            'word_count' => count(preg_split('/\s+/u', trim($bodyText), -1, PREG_SPLIT_NO_EMPTY) ?: []),
        ];
    }

    private function text(DOMXPath $xpath, string $query): ?string
    {
        $node = $xpath->query($query)?->item(0);
        if (! $node) {
            return null;
        }
        $text = trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? '');

        return $text === '' ? null : $text;
    }

    private function attr(DOMXPath $xpath, string $query, string $attribute): ?string
    {
        $node = $xpath->query($query)?->item(0);
        if (! $node instanceof DOMElement || ! $node->hasAttribute($attribute)) {
            return null;
        }
        $value = trim($node->getAttribute($attribute));

        return $value === '' ? null : $value;
    }

    /** @param list<string> $needles */
    private function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if ($needle !== '' && str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    /** @param list<string> $types */
    private function collectTypes(mixed $json, array &$types, int $depth = 0): void
    {
        if (! is_array($json) || $depth > 6 || count($types) > 50) {
            return;
        }
        if (isset($json['@type'])) {
            foreach ((array) $json['@type'] as $type) {
                if (is_string($type)) {
                    $types[] = $type;
                }
            }
        }
        foreach ($json as $value) {
            if (is_array($value)) {
                $this->collectTypes($value, $types, $depth + 1);
            }
        }
    }
}
