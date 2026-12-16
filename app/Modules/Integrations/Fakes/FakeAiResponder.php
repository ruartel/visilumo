<?php

namespace App\Modules\Integrations\Fakes;

use App\Models\Business;
use App\Models\Competitor;
use App\Modules\Integrations\Data\AiRequest;

/**
 * Builds simulated, schema-valid answers for FakeAiProvider from the business context in the request.
 * It only restates what the context contains (findings, metrics, competitors, reviews), always cites
 * evidence ids taken from that context, and prefixes free text with a "simulated" marker.
 */
class FakeAiResponder
{
    private bool $he = true;

    /** @return array{0: string, 1: list<array{url: string, title: string|null}>} */
    public function respond(AiRequest $request, int $call): array
    {
        $this->he = $request->locale !== 'en';
        $context = $this->context($request);

        if ($request->isPlainQuestion()) {
            return $this->geoAnswer($request, $call);
        }

        $out = match ($request->purpose) {
            'business_summary' => $this->summary($context, 3),
            'business_intelligence' => $this->intelligence($context),
            'competitor_analysis' => $this->competitors($context),
            'reputation_analysis' => $this->reputation($context),
            'opportunity_discovery' => $this->opportunities($context),
            'recommendations' => $this->recommendations($context),
            'content_generation' => $this->content($context, $request),
            'business_advisor' => $this->advisor($context, $request),
            'geo_query_generation' => $this->geoQueries($context),
            'mention_extraction' => ['businesses' => []],
            'keyword_suggestion' => $this->keywords($context),
            default => null,
        };

        if ($out === null) {
            return ['[SIMULATED] '.$this->t('תוצאה מדומה לבדיקות בלבד.', 'Simulated output for testing only.'), []];
        }

        return [json_encode($out, JSON_UNESCAPED_UNICODE), []];
    }

    /** @return array<string, mixed> */
    private function context(AiRequest $request): array
    {
        $raw = $request->untrustedContext['business_context'] ?? null;
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    private function t(string $he, string $en): string
    {
        return $this->he ? $he : $en;
    }

    /** @return list<array<string, mixed>> */
    private function findings(array $c): array
    {
        $order = ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3];
        $findings = (array) ($c['findings'] ?? []);
        usort($findings, fn ($a, $b) => ($order[$a['severity'] ?? 'low'] ?? 3) <=> ($order[$b['severity'] ?? 'low'] ?? 3));

        return $findings;
    }

    /** @return array<string, mixed> */
    private function insight(string $title, string $detail, string $kind, array $evidence, string $confidence = 'medium'): array
    {
        return ['title' => mb_substr($title, 0, 160), 'detail' => mb_substr($detail, 0, 600), 'kind' => $kind, 'evidence_ids' => array_values(array_slice(array_unique($evidence), 0, 8)), 'confidence' => $confidence];
    }

    /** @return list<array<string, mixed>> */
    private function weaknesses(array $c, int $max): array
    {
        $out = [];
        foreach (array_slice($this->findings($c), 0, $max) as $f) {
            $out[] = $this->insight(
                (string) ($f['title'] ?? $f['rule']),
                $this->t('ממצא מהסריקה האחרונה (חומרה: ', 'Finding from the latest scan (severity: ').($f['severity'] ?? '').').',
                'verified', array_merge([$f['id']], (array) ($f['evidence'] ?? [])), 'high',
            );
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function strengths(array $c, int $max): array
    {
        $out = [];
        foreach ((array) ($c['evidence'] ?? []) as $e) {
            if (count($out) >= $max) {
                break;
            }
            if (($e['availability'] ?? null) === 'available' && str_starts_with((string) ($e['metric'] ?? ''), 'check.') && ($e['value'] ?? null) === 'pass') {
                $out[] = $this->insight(
                    $this->t('תקין: ', 'In place: ').($e['label'] ?? $e['metric']),
                    $this->t('הבדיקה עברה בסריקה האחרונה.', 'This check passed in the latest scan.'),
                    'verified', [$e['id']], 'high',
                );
            }
        }

        return $out;
    }

    /** @return list<array{title: string, detail: string}> */
    private function missing(array $c, int $max): array
    {
        return array_map(fn ($m) => [
            'title' => mb_substr((string) $m, 0, 160),
            'detail' => $this->t('הנתון לא נאסף או לא זמין. אין להסיק ממנו מסקנות.', 'This data was not collected or is unavailable. No conclusion is drawn from it.'),
        ], array_slice((array) ($c['missing'] ?? []), 0, $max));
    }

    /** @return array<string, mixed> */
    private function summary(array $c, int $max): array
    {
        $name = $c['business']['name'] ?? '';
        $score = $c['score']['overall'] ?? null;
        $count = count((array) ($c['findings'] ?? []));

        return [
            'executive_summary' => $this->t('[סימולציה] ', '[Simulated] ').($score !== null
                ? $this->t("ציון הנראות של {$name} הוא {$score}. נמצאו {$count} נושאים לשיפור בסריקה האחרונה.", "{$name} has a visibility score of {$score}. The latest scan found {$count} areas to improve.")
                : $this->t("עדיין אין ציון נראות ל{$name}. נמצאו {$count} נושאים לשיפור.", "There is no visibility score for {$name} yet. {$count} areas to improve were found.")),
            'strengths' => $this->strengths($c, $max),
            'weaknesses' => $this->weaknesses($c, $max),
            'priorities' => array_map(fn ($w) => array_merge($w, ['kind' => 'recommendation', 'title' => $this->t('לטפל ב: ', 'Fix: ').$w['title']]), $this->weaknesses($c, min(3, $max))),
            'missing_information' => $this->missing($c, 6),
        ];
    }

    /** @return array<string, mixed> */
    private function intelligence(array $c): array
    {
        $base = $this->summary($c, 5);
        $website = array_filter($this->findings($c), fn ($f) => in_array($f['category'] ?? '', ['website', 'performance', 'conversion'], true));
        $search = array_filter($this->findings($c), fn ($f) => ($f['category'] ?? '') === 'search');

        $comp = [];
        foreach (array_slice((array) ($c['competitors'] ?? []), 0, 3) as $competitor) {
            $comp[] = $this->insight(
                $this->t('השוואה ל', 'Compared with ').$competitor['name'],
                $this->t('השוואה מבוססת על המדדים שנאספו בלבד.', 'Based only on the collected metrics.'),
                'interpretation', array_merge([$competitor['id']], (array) ($competitor['evidence'] ?? [])),
            );
        }

        $mapF = fn (array $list) => array_values(array_map(fn ($f) => $this->insight(
            $this->t('הזדמנות: ', 'Opportunity: ').($f['title'] ?? $f['rule']),
            $this->t('תיקון הממצא עשוי לשפר את הנראות. זו הערכה, לא הבטחה.', 'Fixing this may improve visibility. This is an estimate, not a promise.'),
            'recommendation', array_merge([$f['id']], (array) ($f['evidence'] ?? [])),
        ), array_slice($list, 0, 5)));

        $reviews = [];
        if (($c['reviews']['sample_size'] ?? 0) > 0) {
            $ids = array_column((array) $c['reviews']['items'], 'id');
            $reviews[] = $this->insight(
                $this->t('מדגם ביקורות זמין', 'A review sample is available'),
                $this->t('המדגם קטן ואינו מייצג את כל הביקורות.', 'The sample is small and does not represent all reviews.'),
                'verified', array_slice($ids, 0, 3),
            );
        }

        return $base + [
            'problems' => $this->weaknesses($c, 5),
            'competitive_advantages' => [],
            'competitive_disadvantages' => $comp,
            'growth_opportunities' => $mapF(array_slice($this->findings($c), 0, 5)),
            'reputation_insights' => $reviews,
            'website_opportunities' => $mapF(array_values($website)),
            'search_opportunities' => $mapF(array_values($search)),
        ];
    }

    /** @return array<string, mixed> */
    private function competitors(array $c): array
    {
        $own = $c['business_metrics'] ?? [];
        $rows = [];
        $gaps = [];
        foreach (array_slice((array) ($c['competitors'] ?? []), 0, 5) as $competitor) {
            $ev = array_merge([$competitor['id']], (array) ($competitor['evidence'] ?? []));
            $strengths = $weaknesses = [];
            if (($competitor['rating'] ?? null) !== null && ($own['rating'] ?? null) !== null) {
                $better = $competitor['rating'] > $own['rating'];
                $item = $this->insight(
                    $this->t('דירוג ', 'Rating ').$competitor['rating'],
                    $this->t('הדירוג נמדד ממקור הנתונים בסריקה.', 'Rating as collected in the scan.'),
                    'verified', $ev, 'high',
                );
                $better ? $strengths[] = $item : $weaknesses[] = $item;
            }
            if (($competitor['search_appearances'] ?? null) !== null && ($own['search_appearances'] ?? null) !== null && $competitor['search_appearances'] > $own['search_appearances']) {
                $strengths[] = $this->insight(
                    $this->t('מופיע ביותר חיפושים שנבדקו', 'Appears in more checked searches'),
                    $this->t('הסיבה אינה ידועה; ייתכן שזה קשור לתוכן האתר (השערה).', 'The reason is unknown; it may relate to website content (hypothesis).'),
                    'hypothesis', $ev,
                );
                $gaps[] = ['area' => 'search', 'title' => $this->t('פער בנראות בחיפוש מול ', 'Search visibility gap vs ').$competitor['name'], 'detail' => $this->t('המתחרה הופיע ביותר מילות מפתח שנבדקו.', 'The competitor appeared for more of the checked keywords.'), 'kind' => 'verified', 'evidence_ids' => $ev];
            }
            $rows[] = ['competitor_ref' => $competitor['id'], 'strengths' => $strengths, 'weaknesses' => $weaknesses];
        }

        return [
            'summary' => $this->t('[סימולציה] השוואה למתחרים שאושרו, על בסיס המדדים שנאספו בלבד.', '[Simulated] Comparison with confirmed competitors, based only on collected metrics.'),
            'competitors' => $rows,
            'gaps' => array_slice($gaps, 0, 8),
            'differentiation' => [],
            'content_opportunities' => [],
            'priorities' => array_map(fn ($g) => $this->insight($g['title'], $g['detail'], 'recommendation', $g['evidence_ids']), array_slice($gaps, 0, 3)),
        ];
    }

    /** @return array<string, mixed> */
    private function reputation(array $c): array
    {
        $items = (array) ($c['reviews']['items'] ?? []);
        $positive = array_values(array_filter($items, fn ($r) => ($r['rating'] ?? 0) >= 4));
        $negative = array_values(array_filter($items, fn ($r) => ($r['rating'] ?? 5) <= 2));
        $themes = [];
        if ($positive) {
            $themes[] = ['title' => $this->t('שביעות רצון מהשירות', 'Satisfaction with the service'), 'detail' => $this->t('ביקורות חיוביות במדגם.', 'Positive reviews in the sample.'), 'category' => 'service_quality', 'sentiment' => 'positive', 'review_count' => count($positive), 'evidence_ids' => array_slice(array_column($positive, 'id'), 0, 8)];
        }
        if ($negative) {
            $themes[] = ['title' => $this->t('חוויית לקוח שלילית', 'Negative customer experience'), 'detail' => $this->t('ביקורות שליליות במדגם.', 'Negative reviews in the sample.'), 'category' => 'customer_experience', 'sentiment' => 'negative', 'review_count' => count($negative), 'evidence_ids' => array_slice(array_column($negative, 'id'), 0, 8)];
        }

        return [
            'summary' => $this->t('[סימולציה] ניתוח של מדגם ביקורות מוגבל בלבד.', '[Simulated] Analysis of a limited review sample only.'),
            'themes' => $themes,
            'suggested_actions' => $negative ? [['title' => $this->t('להשיב לביקורות השליליות', 'Reply to the negative reviews'), 'detail' => $this->t('תשובה עניינית ומנומסת מראה ללקוחות עתידיים שאכפת לכם.', 'A calm, polite reply shows future customers that you care.'), 'evidence_ids' => array_slice(array_column($negative, 'id'), 0, 3)]] : [],
            'response_drafts' => array_map(fn ($r) => ['review_ref' => $r['id'], 'draft' => $this->t('תודה ששיתפת. נשמח לשמוע עוד ולתקן — אפשר לפנות אלינו ישירות.', 'Thank you for sharing. We would like to hear more and make it right — please contact us directly.')], array_slice($negative, 0, 5)),
        ];
    }

    /** @return array<string, mixed> */
    private function opportunities(array $c): array
    {
        $map = ['website' => 'website_conversion', 'conversion' => 'website_conversion', 'performance' => 'website_conversion', 'search' => 'local_search_gap', 'profile' => 'business_profile', 'reputation' => 'reputation', 'consistency' => 'information_inconsistency'];
        $out = [];
        foreach (array_slice($this->findings($c), 0, 6) as $f) {
            $category = ($f['rule'] ?? '') === 'no_structured_data' ? 'structured_data' : ($map[$f['category'] ?? ''] ?? 'content_gap');
            $out[] = [
                'category' => $category,
                'title' => mb_substr($this->t('הזדמנות: ', 'Opportunity: ').($f['title'] ?? $f['rule']), 0, 160),
                'description' => $this->t('מבוסס על ממצא מהסריקה האחרונה.', 'Based on a finding from the latest scan.'),
                'evidence_ids' => array_values(array_slice(array_merge([$f['id']], (array) ($f['evidence'] ?? [])), 0, 8)),
                'impact' => in_array($f['severity'] ?? '', ['critical', 'high'], true) ? 'high' : 'medium',
                'effort' => $f['effort'] ?? 'medium',
                'confidence' => 'medium',
                'goal' => $c['goals'][0]['goal'] ?? null,
                'suggested_implementation' => $this->t('ראו את שלבי הביצוע בהמלצה המתאימה.', 'See the steps in the matching recommendation.'),
            ];
        }
        if (isset($c['geo']['id']) && ($c['geo']['mention_rate'] ?? 100) < 30) {
            $out[] = ['category' => 'ai_discoverability', 'title' => $this->t('שיפור הנראות במנועי AI', 'Improve visibility in AI assistants'), 'description' => $this->t('העסק הוזכר במעט תשובות במדגם.', 'The business was mentioned in few sampled answers.'), 'evidence_ids' => [$c['geo']['id']], 'impact' => 'medium', 'effort' => 'medium', 'confidence' => 'low', 'goal' => 'ai_visibility', 'suggested_implementation' => $this->t('הוסיפו עמודי שירות ברורים ושאלות נפוצות.', 'Add clear service pages and FAQs.')];
        }

        return ['opportunities' => array_slice($out, 0, 8)];
    }

    /** @return array<string, mixed> */
    private function recommendations(array $c): array
    {
        $out = [];
        foreach (array_slice((array) ($c['competitors'] ?? []), 0, 1) as $competitor) {
            if (($competitor['search_appearances'] ?? 0) > ($c['business_metrics']['search_appearances'] ?? 0)) {
                $out[] = $this->rec(
                    $this->t('לחזק עמודי שירות מול ', 'Strengthen service pages vs ').$competitor['name'], 'competitor_strategy',
                    $this->t('המתחרה מופיע ביותר חיפושים שנבדקו.', 'The competitor appears in more of the checked searches.'),
                    array_merge([$competitor['id']], (array) ($competitor['evidence'] ?? [])), 'medium', 'medium', 'repeat_scan',
                );
            }
        }
        if (isset($c['geo']['id'])) {
            $out[] = $this->rec($this->t('לשפר נראות בתשובות של מנועי AI', 'Improve visibility in AI assistant answers'), 'geo',
                $this->t('העסק הוזכר רק בחלק מהתשובות במדגם.', 'The business was mentioned in only some sampled answers.'), [$c['geo']['id']], 'medium', 'medium', 'geo_run');
        }
        if (($c['reviews']['sample_size'] ?? 0) > 0) {
            $out[] = $this->rec($this->t('לענות לביקורות באופן קבוע', 'Reply to reviews regularly'), 'reputation',
                $this->t('יש ביקורות במדגם שלא ברור אם נענו.', 'There are reviews in the sample that may not have replies.'), array_slice(array_column((array) $c['reviews']['items'], 'id'), 0, 3), 'medium', 'low', 'check_listing');
        }
        // One recommendation that overlaps a rule-based finding (deduplicated by RecommendationService).
        if ($f = $this->findings($c)[0] ?? null) {
            $out[] = $this->rec((string) ($f['title'] ?? $f['rule']), 'website', $this->t('ממצא מהסריקה.', 'A scan finding.'), [$f['id']], 'high', $f['effort'] ?? 'medium', 'repeat_scan');
        }

        return ['recommendations' => array_slice($out, 0, 10)];
    }

    /** @return array<string, mixed> */
    private function rec(string $title, string $category, string $problem, array $evidence, string $impact, string $effort, string $verify): array
    {
        return [
            'title' => mb_substr($title, 0, 160),
            'category' => $category,
            'suggested_priority' => 'critical', // deliberately high: the deterministic prioritizer must not trust it
            'impact' => $impact,
            'effort' => in_array($effort, ['high', 'medium', 'low'], true) ? $effort : 'medium',
            'confidence' => 'medium',
            'problem' => $problem,
            'business_impact' => $this->t('נראות נמוכה עלולה לגרום ללקוחות לבחור במתחרים. זו הערכה.', 'Low visibility may lead customers to choose competitors. This is an estimate.'),
            'recommended_action' => $this->t('[סימולציה] בצעו את השלבים הבאים.', '[Simulated] Follow the steps below.'),
            'implementation_steps' => [$this->t('בדקו את המצב הנוכחי', 'Review the current state'), $this->t('בצעו את השינוי', 'Make the change'), $this->t('הריצו סריקה חוזרת', 'Run another scan')],
            'evidence_ids' => array_values(array_slice(array_unique($evidence), 0, 8)),
            'verification_method' => $verify,
            'cost_range' => 'free',
            'tech_level' => 'basic',
            'goal' => null,
        ];
    }

    /** @return array<string, mixed> */
    private function content(array $c, AiRequest $request): array
    {
        $b = (array) ($c['business'] ?? []);
        $name = (string) ($b['name'] ?? '');
        $category = (string) ($b['category'] ?? '');
        $city = (string) ($b['city'] ?? '');
        $text = $this->t(
            "[סימולציה] {$name} — {$category} ב{$city}. [הוסיפו כאן את השירותים העיקריים שלכם]. צרו קשר עוד היום.",
            "[Simulated] {$name} — {$category} in {$city}. [Add your main services here]. Contact us today.",
        );

        return [
            'content' => $text,
            'notes' => [$this->t('טיוטה מדומה. ערכו לפני שימוש.', 'Simulated draft. Edit before use.')],
            'claims_to_verify' => [$this->t('השירותים העיקריים', 'Main services')],
        ];
    }

    /** @return array<string, mixed> */
    private function advisor(array $c, AiRequest $request): array
    {
        $findings = $this->findings($c);
        if ($findings === []) {
            return [
                'answer' => $this->t('[סימולציה] אין לי מספיק נתונים על העסק כדי לענות. הריצו סריקה כדי שאוכל לעזור.', '[Simulated] I do not have enough data about this business to answer. Run a scan so I can help.'),
                'evidence_ids' => [],
                'insufficient_data' => true,
                'suggested_followups' => [],
            ];
        }
        $top = array_slice($findings, 0, 3);
        $list = implode(', ', array_map(fn ($f) => $f['title'] ?? $f['rule'], $top));

        return [
            'answer' => $this->t('[סימולציה] לפי הסריקה האחרונה, כדאי להתחיל ב: ', '[Simulated] Based on the latest scan, start with: ').$list.'.',
            'evidence_ids' => array_column($top, 'id'),
            'insufficient_data' => false,
            'suggested_followups' => [$this->t('מה אפשר לשפר בלי לשלם?', 'What can I improve for free?')],
        ];
    }

    /** @return array<string, mixed> */
    private function geoQueries(array $c): array
    {
        $category = (string) ($c['business']['category'] ?? '');
        $city = (string) ($c['business']['city'] ?? '');

        return ['queries' => [
            ['text' => $this->t("איזה {$category} מומלץ ב{$city}?", "Which {$category} is recommended in {$city}?"), 'query_type' => 'local_recommendation', 'locale' => $this->he ? 'he' : 'en'],
            ['text' => $this->t("מה חשוב לבדוק כשבוחרים {$category}?", "What should I check when choosing a {$category}?"), 'query_type' => 'informational', 'locale' => $this->he ? 'he' : 'en'],
        ]];
    }

    /** @return array<string, mixed> */
    private function keywords(array $c): array
    {
        $category = (string) ($c['business']['category'] ?? '');
        $city = (string) ($c['business']['city'] ?? '');

        return ['keywords' => [
            ['keyword' => trim("{$category} {$city}"), 'intent' => 'local', 'reason' => $this->t('שילוב תחום ועיר.', 'Category plus city.')],
        ]];
    }

    /**
     * Simulated AI-assistant answer for a GEO question. Names come from the business and its competitors
     * (loaded by id, constrained to the request's organization); whether the business appears varies by call.
     *
     * @return array{0: string, 1: list<array{url: string, title: string|null}>}
     */
    private function geoAnswer(AiRequest $request, int $call): array
    {
        $business = $request->businessId && $request->organizationId
            ? Business::withoutGlobalScopes()->where('organization_id', $request->organizationId)->find($request->businessId)
            : null;
        $competitors = $business
            ? Competitor::withoutGlobalScopes()->where('organization_id', $business->organization_id)->where('business_id', $business->getKey())->where('status', 'active')->orderBy('id')->limit(3)->get()
            : collect();

        $seed = crc32((string) $request->plainQuestion.'|'.$call);
        $names = [];
        foreach ($competitors as $i => $competitor) {
            if (($seed >> $i) & 1 || $i === 0) {
                $names[] = $competitor->name;
            }
        }
        $mentionBusiness = $business && ($seed % 3 !== 0);
        if ($mentionBusiness) {
            array_splice($names, $seed % (count($names) + 1), 0, [$business->name]);
        }
        $names[] = $this->t('מרכז דוגמה (שם מדומה)', 'Example Center (simulated name)');

        $lines = [$this->t('[סימולציה] הנה כמה אפשרויות מומלצות:', '[Simulated] Here are some recommended options:')];
        foreach ($names as $n => $name) {
            $lines[] = ($n + 1).'. '.$name;
        }
        $lines[] = $this->t('כדאי לבדוק ביקורות ולהשוות מחירים לפני שבוחרים.', 'Check reviews and compare prices before choosing.');

        $citations = [];
        if ($request->webSearch) {
            if ($mentionBusiness && $business->website_url) {
                $citations[] = ['url' => $business->website_url, 'title' => $business->name];
            }
            $citations[] = ['url' => 'https://directory.example.com/listing', 'title' => 'Example directory'];
        }

        return [implode("\n", $lines), $citations];
    }
}
