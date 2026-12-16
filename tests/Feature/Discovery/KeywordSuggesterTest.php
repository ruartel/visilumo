<?php

namespace Tests\Feature\Discovery;

use App\Models\Business;
use App\Modules\Discovery\KeywordSuggester;
use Tests\TestCase;

class KeywordSuggesterTest extends TestCase
{
    public function test_hebrew_suggestions_are_deterministic_and_use_templates(): void
    {
        $business = new Business([
            'name' => 'מרפאת שיניים דוגמה',
            'category' => 'מרפאת שיניים',
            'services' => ['הלבנת שיניים', 'שתלים'],
            'service_areas' => ['קריות'],
            'locale' => 'he',
        ]);

        $a = app(KeywordSuggester::class)->suggest($business, 'חיפה');
        $b = app(KeywordSuggester::class)->suggest($business, 'חיפה');

        $this->assertSame($a, $b);
        $this->assertSame('מרפאת שיניים דוגמה', $a[0], 'Brand keyword first.');
        $this->assertContains('מרפאת שיניים בחיפה', $a);
        $this->assertContains('הלבנת שיניים בחיפה', $a);
        $this->assertContains('שתלים בחיפה', $a);
        $this->assertLessThanOrEqual(15, count($a));
        $this->assertSame($a, array_values(array_unique($a)));
    }

    public function test_english_templates_and_max(): void
    {
        $business = new Business(['name' => 'Demo Cafe', 'category' => 'Cafe', 'locale' => 'en']);

        $keywords = app(KeywordSuggester::class)->suggest($business, 'Tel Aviv', 3);

        $this->assertSame(['demo cafe', 'cafe in tel aviv', 'cafe tel aviv'], $keywords);
    }

    public function test_business_without_location_still_gets_place_independent_keywords(): void
    {
        $business = new Business(['name' => 'Online Tutor', 'category' => 'Math tutor', 'locale' => 'en']);

        $keywords = app(KeywordSuggester::class)->suggest($business, null);

        $this->assertContains('math tutor near me', $keywords);
    }
}
