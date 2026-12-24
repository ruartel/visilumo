<?php

namespace App\Modules\WebsiteAudit;

use App\Enums\AuditCheckStatus as S;
use App\Enums\FindingSeverity as Sev;
use App\Modules\Integrations\Data\AuditCheckResult;
use App\Modules\Security\Http\FetchResult;

/**
 * Deterministic website checks over crawled pages. A check that cannot be evaluated is NotCollected
 * (excluded from scores), never a failure.
 */
class AuditCheckRunner
{
    /**
     * @param  array<string, mixed>  $site  https, ssl_valid, http_redirects_to_https, robots_status, robots_allows_home,
     *                                      sitemap_status, links (checked/broken)
     * @param  list<array<string, mixed>>  $pages
     * @return list<AuditCheckResult>
     */
    public function run(array $site, array $pages): array
    {
        $home = $pages[0] ?? null;
        $h = $home['analysis'] ?? null;
        $analyzed = array_values(array_filter(array_map(fn ($p) => $p['analysis'] ?? null, $pages)));
        $any = fn (string $key) => $analyzed === [] ? null : collect($analyzed)->contains(fn ($a) => ! empty($a[$key]));
        $checks = [];
        $add = function (string $key, string $category, S $status, Sev $severity, array $details = []) use (&$checks) {
            $checks[] = new AuditCheckResult($key, $category, $status, $severity, $details);
        };
        $nc = S::NotCollected;

        // Technical
        $status = $home['status'] ?? null;
        $unknown = $home === null || FetchResult::inconclusive($status, $home['error'] ?? null);
        $add('http_status', 'technical', $unknown ? $nc : ($status !== null && $status < 300 ? S::Pass : S::Fail), Sev::Critical, ['status' => $status, 'error' => $home['error'] ?? null]);
        $add('https', 'technical', $site['https'] === null ? $nc : ($site['https'] ? S::Pass : S::Fail), Sev::High);
        $add('ssl_valid', 'technical', $site['ssl_valid'] === null ? ($site['https'] === false ? S::NotApplicable : $nc) : ($site['ssl_valid'] ? S::Pass : S::Fail), Sev::High);
        $add('http_to_https_redirect', 'technical', $site['http_redirects_to_https'] === null ? ($site['https'] === false ? S::NotApplicable : $nc) : ($site['http_redirects_to_https'] ? S::Pass : S::Warn), Sev::Medium);
        $redirects = $home['redirects'] ?? null;
        $add('redirect_chain', 'technical', $redirects === null ? $nc : ($redirects <= 2 ? S::Pass : S::Warn), Sev::Low, ['redirects' => $redirects]);
        $add('robots_txt', 'technical', match ($site['robots_status']) {
            'found' => S::Pass, 'missing' => S::Warn, 'disallowed' => S::Pass, default => $nc,
        }, Sev::Low, ['status' => $site['robots_status']]);
        $add('robots_allows_homepage', 'technical', $site['robots_allows_home'] === null ? $nc : ($site['robots_allows_home'] ? S::Pass : S::Fail), Sev::High);
        $add('sitemap', 'technical', match ($site['sitemap_status']) {
            'found' => S::Pass, 'missing' => S::Warn, default => $nc,
        }, Sev::Medium, ['status' => $site['sitemap_status']]);

        if ($h) {
            $noindex = $h['noindex'] || str_contains(strtolower((string) ($home['x_robots_tag'] ?? '')), 'noindex');
            $add('homepage_indexable', 'technical', $noindex ? S::Fail : S::Pass, Sev::Critical);
            $add('canonical', 'technical', $h['canonical'] ? S::Pass : S::Warn, Sev::Medium, ['canonical' => $h['canonical']]);
            $mixed = array_sum(array_map(fn ($a) => $a['mixed_content_count'] ?? 0, $analyzed));
            $add('mixed_content', 'technical', $site['https'] ? ($mixed === 0 ? S::Pass : S::Fail) : S::NotApplicable, Sev::Medium, ['count' => $mixed]);
        } else {
            foreach (['homepage_indexable' => Sev::Critical, 'canonical' => Sev::Medium, 'mixed_content' => Sev::Medium] as $key => $sev) {
                $add($key, 'technical', $nc, $sev);
            }
        }
        $links = $site['links'] ?? null;
        $add('broken_internal_links', 'technical', $links === null || $links['checked'] === 0 ? $nc : ($links['broken'] === [] ? S::Pass : S::Fail), Sev::High, [
            'checked' => $links['checked'] ?? 0, 'broken' => count($links['broken'] ?? []), 'samples' => array_slice($links['broken'] ?? [], 0, 5),
        ]);

        // On-page (homepage; duplicates across crawled pages)
        if ($h) {
            $titleLength = $h['title'] ? mb_strlen($h['title']) : 0;
            $add('title', 'onpage', $titleLength === 0 ? S::Fail : ($titleLength >= 10 && $titleLength <= 70 ? S::Pass : S::Warn), Sev::High, ['length' => $titleLength]);
            $descLength = $h['meta_description'] ? mb_strlen($h['meta_description']) : 0;
            $add('meta_description', 'onpage', $descLength === 0 ? S::Fail : ($descLength >= 50 && $descLength <= 170 ? S::Pass : S::Warn), Sev::Medium, ['length' => $descLength]);
            $add('h1', 'onpage', $h['h1_count'] === 1 ? S::Pass : ($h['h1_count'] === 0 ? S::Fail : S::Warn), Sev::Medium, ['count' => $h['h1_count']]);
            $add('heading_structure', 'onpage', $h['headings'] === [] ? S::Fail : ($this->headingsSkipLevels($h['headings']) ? S::Warn : S::Pass), Sev::Low);
            $images = array_sum(array_map(fn ($a) => $a['images'], $analyzed));
            $missing = array_sum(array_map(fn ($a) => $a['images_missing_alt'], $analyzed));
            $ratio = $images > 0 ? $missing / $images : 0;
            $add('image_alt', 'onpage', $images === 0 ? S::NotApplicable : ($ratio <= 0.1 ? S::Pass : ($ratio <= 0.5 ? S::Warn : S::Fail)), Sev::Low, ['images' => $images, 'missing_alt' => $missing]);
            $og = $h['open_graph'];
            $add('open_graph', 'onpage', in_array('og:title', $og, true) && in_array('og:image', $og, true) ? S::Pass : ($og === [] ? S::Fail : S::Warn), Sev::Low, ['tags' => $og]);
            $types = array_values(array_unique(array_merge(...array_map(fn ($a) => $a['structured_data'], $analyzed))));
            $add('structured_data', 'onpage', $types === [] ? S::Warn : S::Pass, Sev::Medium, ['types' => array_slice($types, 0, 10), 'local_business' => (bool) array_intersect($types, ['LocalBusiness', 'Organization', 'Restaurant', 'Store', 'ProfessionalService', 'MedicalBusiness', 'LegalService', 'HomeAndConstructionBusiness'])]);
            $add('lang_attribute', 'onpage', $h['lang'] ? S::Pass : S::Warn, Sev::Low, ['lang' => $h['lang']]);
            $add('viewport', 'onpage', $h['has_viewport'] ? S::Pass : S::Fail, Sev::High);
            $titles = array_filter(array_map(fn ($a) => $a['title'], $analyzed));
            $duplicates = count($titles) - count(array_unique($titles));
            $add('duplicate_titles', 'onpage', count($analyzed) < 2 ? S::NotApplicable : ($duplicates === 0 ? S::Pass : S::Warn), Sev::Medium, ['duplicates' => $duplicates]);
        } else {
            foreach (['title' => Sev::High, 'meta_description' => Sev::Medium, 'h1' => Sev::Medium, 'heading_structure' => Sev::Low, 'image_alt' => Sev::Low, 'open_graph' => Sev::Low, 'structured_data' => Sev::Medium, 'lang_attribute' => Sev::Low, 'viewport' => Sev::High, 'duplicate_titles' => Sev::Medium] as $key => $sev) {
                $add($key, 'onpage', $nc, $sev);
            }
        }

        // Conversion (any crawled page)
        $bool = fn (?bool $v, S $missing = S::Fail) => $v === null ? $nc : ($v ? S::Pass : $missing);
        $add('phone_visible', 'conversion', $bool($any('has_phone')), Sev::High, ['click_to_call' => (bool) $any('tel_links')]);
        $add('click_to_call', 'conversion', $bool($any('tel_links'), S::Warn), Sev::Medium);
        $add('email_visible', 'conversion', $bool($any('has_email'), S::Warn), Sev::Low);
        $add('whatsapp', 'conversion', $bool($any('whatsapp'), S::Warn), Sev::Medium);
        $add('contact_page', 'conversion', $bool($any('contact_links'), S::Warn), Sev::Medium);
        $add('contact_form', 'conversion', $bool($any('contact_form'), S::Warn), Sev::Medium);
        $add('call_to_action', 'conversion', $bool($any('cta_count')), Sev::Medium);
        $add('social_links', 'conversion', $bool($any('social'), S::Warn), Sev::Low, ['networks' => array_values(array_unique(array_merge(...array_map(fn ($a) => $a['social'], $analyzed ?: [['social' => []]]))))]);
        $add('address_visible', 'conversion', $bool($any('has_address'), S::Warn), Sev::Low);

        return $checks;
    }

    /** @param list<int> $levels */
    private function headingsSkipLevels(array $levels): bool
    {
        $previous = 0;
        foreach ($levels as $level) {
            if ($level > $previous + 1 && $previous !== 0) {
                return true;
            }
            $previous = $level;
        }

        return false;
    }
}
