<?php

namespace Tests\Feature\Localization;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_hebrew_is_rendered_right_to_left(): void
    {
        config(['app.locale' => 'he']);

        $this->get('/login')
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('lang="he"', false)
            ->assertSee('התחברות');
    }

    public function test_switching_to_english_renders_left_to_right(): void
    {
        config(['app.locale' => 'he']);

        $this->get('/locale/en')->assertRedirect();
        $this->get('/login')->assertSee('dir="ltr"', false)->assertSee('Log in');
    }

    public function test_authenticated_user_locale_preference_is_persisted(): void
    {
        [$owner] = $this->createTenant(userAttributes: ['locale' => 'en']);

        $this->actingAs($owner)->get('/locale/he');
        $this->assertSame('he', $owner->fresh()->locale);

        $this->actingAs($owner->fresh())->get('/dashboard')->assertSee('dir="rtl"', false)->assertSee('לוח בקרה');
    }

    public function test_unknown_locale_is_rejected(): void
    {
        $this->get('/locale/xx')->assertNotFound();
    }

    public function test_validation_messages_are_translated_to_hebrew(): void
    {
        [$owner] = $this->createTenant(userAttributes: ['locale' => 'he']);

        $this->actingAs($owner)
            ->from('/businesses/create')
            ->post('/businesses', ['name' => '', 'city' => 'חיפה', 'locale' => 'he', 'website_url' => 'http://127.0.0.1'])
            ->assertSessionHasErrors([
                'name' => 'השדה שם הוא חובה.',
                'website_url' => 'יש להזין את שם הדומיין של האתר ולא כתובת IP.',
            ]);
    }

    public function test_every_english_translation_key_exists_in_hebrew(): void
    {
        foreach (glob(lang_path('en/*.php')) as $file) {
            $group = basename($file, '.php');
            if (in_array($group, ['validation'], true)) {
                continue; // Hebrew validation intentionally covers only the rules in use.
            }
            $en = Arr::dot(require $file);
            $hePath = lang_path("he/{$group}.php");
            $this->assertFileExists($hePath, "Missing Hebrew file for {$group}");
            $he = Arr::dot(require $hePath);
            $this->assertSame([], array_values(array_diff(array_keys($en), array_keys($he))), "Missing Hebrew keys in {$group}");
        }
    }
}
