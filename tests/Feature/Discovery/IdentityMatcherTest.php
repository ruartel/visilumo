<?php

namespace Tests\Feature\Discovery;

use App\Enums\DataProvenance;
use App\Models\Business;
use App\Modules\Discovery\Data\MatchResult;
use App\Modules\Discovery\IdentityMatcher;
use App\Modules\Integrations\Data\BusinessProfile;
use Tests\TestCase;

class IdentityMatcherTest extends TestCase
{
    private function business(array $attributes = []): Business
    {
        return new Business(array_merge([
            'name' => 'Acme Dental',
            'phone' => '04-1234567',
            'website_url' => 'https://acme-dental.example.com',
            'country_code' => 'IL',
        ], $attributes));
    }

    private function profile(array $attributes = []): BusinessProfile
    {
        return new BusinessProfile(...array_merge([
            'providerId' => 'p1',
            'name' => 'Acme Dental',
            'provider' => 'test',
            'provenance' => DataProvenance::Verified,
            'address' => 'Herzl 1, Haifa',
            'phone' => '+972 4 123 4567',
            'websiteUrl' => 'http://www.acme-dental.example.com/',
        ], $attributes));
    }

    public function test_all_signals_matching_gives_high_confidence_with_explanation(): void
    {
        $result = app(IdentityMatcher::class)->match($this->business(), $this->profile(), 'Haifa', 'Herzl 1');

        $this->assertSame(100, $result->confidence);
        $this->assertSame(MatchResult::HIGH, $result->band);
        $this->assertSame(['name', 'phone', 'website', 'location'], array_map(fn ($s) => $s->key, $result->signals));
        $this->assertSame(['match', 'match', 'match', 'match'], array_map(fn ($s) => $s->outcome, $result->signals));
    }

    public function test_contradicting_phone_caps_confidence_below_high(): void
    {
        $result = app(IdentityMatcher::class)->match($this->business(), $this->profile(['phone' => '03-9999999']), 'Haifa', 'Herzl 1');

        $this->assertLessThan(80, $result->confidence);
        $this->assertSame('mismatch', $result->signals[1]->outcome);
    }

    public function test_provider_missing_values_are_not_rewarded(): void
    {
        $result = app(IdentityMatcher::class)->match($this->business(), $this->profile(['phone' => null, 'websiteUrl' => null]), 'Haifa');

        $this->assertSame('missing', $result->signals[1]->outcome);
        $this->assertSame(0, $result->signals[1]->points);
        $this->assertSame(60, $result->confidence, '45 + 15 of 100 possible points');
    }

    public function test_name_only_comparison_is_capped(): void
    {
        $business = $this->business(['phone' => null, 'website_url' => null]);
        $result = app(IdentityMatcher::class)->match($business, $this->profile());

        $this->assertTrue($result->nameOnly);
        $this->assertSame(IdentityMatcher::NAME_ONLY_CAP, $result->confidence);
        $this->assertSame(MatchResult::MEDIUM, $result->band);
    }

    public function test_alternative_names_are_considered(): void
    {
        $business = $this->business(['name' => 'Something Else', 'alternative_names' => ['Acme Dental']]);
        $result = app(IdentityMatcher::class)->match($business, $this->profile(), 'Haifa');

        $this->assertSame('match', $result->signals[0]->outcome);
    }

    public function test_ambiguity_detection(): void
    {
        $this->assertTrue(IdentityMatcher::isAmbiguous([85, 78, 20]));
        $this->assertFalse(IdentityMatcher::isAmbiguous([95, 45, 20]));
        $this->assertFalse(IdentityMatcher::isAmbiguous([60]));
        $this->assertFalse(IdentityMatcher::isAmbiguous([]));
    }
}
