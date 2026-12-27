<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\AiSettingsPage;
use App\Filament\Resources\Ai\ManageAiPromptVersions;
use App\Filament\Resources\Ai\ManageAiTaskRoutes;
use App\Models\AiModel;
use App\Models\AiPrompt;
use App\Models\AiPromptVersion;
use App\Models\AiTaskRoute;
use App\Models\User;
use App\Modules\Ai\AiSettings;
use App\Modules\Ai\Prompts\PromptRepository;
use Database\Seeders\AiSeeder;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class AiAdminTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin' => true])->save();

        return $admin;
    }

    public function test_super_admin_can_open_every_ai_admin_page(): void
    {
        $this->seed(AiSeeder::class);
        $this->actingAs($this->superAdmin());

        foreach (['/admin/ai-models', '/admin/ai-task-routes', '/admin/ai-prompt-versions', '/admin/ai-executions', '/admin/intelligence-reports',
            '/admin/geo-runs', '/admin/recommendations', '/admin/generated-contents', '/admin/ai-settings', '/admin'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_regular_users_cannot_open_ai_admin_pages(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['/admin/ai-models', '/admin/ai-task-routes', '/admin/ai-prompt-versions', '/admin/ai-settings', '/admin/ai-executions'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_paid_models_are_seeded_disabled_with_dated_prices(): void
    {
        $this->seed(AiSeeder::class);

        $this->assertDatabaseHas('ai_models', ['provider' => 'anthropic', 'model' => 'claude-haiku-5-5', 'is_enabled' => false, 'input_micros_per_mtok' => 100_000, 'output_micros_per_mtok' => 500_000]);
        $this->assertDatabaseHas('ai_models', ['provider' => 'openai', 'model' => 'gpt-5.4-mini', 'is_enabled' => false]);
        $this->assertDatabaseHas('ai_models', ['provider' => 'openai', 'model' => 'gpt-6.3-astra', 'is_enabled' => false, 'input_micros_per_mtok' => 8_000_000, 'cached_input_micros_per_mtok' => 400_000, 'output_micros_per_mtok' => 40_000_000, 'prices_checked_at' => '2026-12-27']);
        $this->assertDatabaseMissing('ai_models', ['provider' => 'openai', 'is_enabled' => true]);
        $this->assertDatabaseMissing('ai_task_routes', ['provider' => 'openai']);
        $this->assertSame(0, AiModel::query()->where('provider', '!=', 'fake')->whereNull('prices_checked_at')->count());
    }

    public function test_ai_settings_page_saves_kill_switch_and_budgets(): void
    {
        $this->actingAs($this->superAdmin());
        Filament::setCurrentPanel('admin');

        Livewire::test(AiSettingsPage::class)
            ->set('data.kill_switch', true)
            ->set('data.daily_usd', 3.5)
            ->set('data.geo_samples', 9)
            ->call('save')
            ->assertHasErrors(['data.geo_samples']);
        $this->assertFalse(app(AiSettings::class)->killSwitchEnabled(), 'Invalid input saves nothing.');

        Livewire::test(AiSettingsPage::class)
            ->set('data.kill_switch', true)
            ->set('data.daily_usd', 3.5)
            ->set('data.geo_samples', 4)
            ->call('save')
            ->assertHasNoErrors();

        $settings = app(AiSettings::class);
        $this->assertTrue($settings->killSwitchEnabled());
        $this->assertSame(3_500_000, $settings->dailyBudgetMicros());
        $this->assertSame(4, $settings->geoSamplesPerQuery());
    }

    public function test_prompt_versions_draft_publish_and_rollback(): void
    {
        $admin = $this->superAdmin();
        $repo = app(PromptRepository::class);
        $repo->ensureSeeded();
        $prompt = AiPrompt::query()->where('key', 'business_summary')->firstOrFail();
        $v1 = $prompt->publishedVersion;

        $draft = $repo->createDraft($prompt, $admin, ['system_instructions' => $v1->system_instructions."\nBe brief.", 'change_note' => 'shorter']);
        $this->assertSame('draft', $draft->status);
        $repo->publish($draft, $admin);
        $this->assertSame($draft->id, $repo->published('business_summary')->id);
        $this->assertSame('archived', $v1->fresh()->status);

        $repo->publish($v1->fresh(), $admin); // rollback
        $this->assertSame($v1->id, $repo->published('business_summary')->id);

        $this->expectException(InvalidArgumentException::class);
        $repo->updateDraft($v1->fresh(), ['system_instructions' => 'changed']); // published versions are immutable
    }

    public function test_publishing_rejects_unknown_placeholders_and_template_code(): void
    {
        $admin = $this->superAdmin();
        $repo = app(PromptRepository::class);
        $repo->ensureSeeded();
        $prompt = AiPrompt::query()->where('key', 'business_summary')->firstOrFail();

        foreach (['Use {{ api_key }} here.', 'Run @php echo 1; @endphp', 'Show {!! $secret !!}', '{{ config("app.key") }}'] as $template) {
            $draft = $repo->createDraft($prompt, $admin, ['user_template' => $template]);
            try {
                $repo->publish($draft, $admin);
                $this->fail('Published an unsafe template: '.$template);
            } catch (InvalidArgumentException) {
                $this->assertSame('draft', $draft->fresh()->status);
            }
        }
    }

    public function test_prompt_test_run_uses_the_fake_provider_only(): void
    {
        $this->seed(AiSeeder::class);
        $this->actingAs($this->superAdmin());
        Filament::setCurrentPanel('admin');
        $version = AiPromptVersion::query()->whereHas('prompt', fn ($q) => $q->where('key', 'recommendations'))->firstOrFail();

        Livewire::test(ManageAiPromptVersions::class)
            ->callTableAction('testRun', $version, ['locale' => 'en'])
            ->assertNotified();

        $this->assertDatabaseHas('ai_executions', ['task_type' => 'recommendations', 'provider' => 'fake']);
        $this->assertDatabaseMissing('ai_executions', ['provider' => 'openai']);
    }

    public function test_route_model_choices_follow_the_provider(): void
    {
        $route = $this->openRoute();
        AiModel::query()->where('model', 'gpt-5.4-nano')->update(['is_enabled' => true]);

        // The only enabled model is selected; the disabled one is listed but rejected.
        Livewire::test(ManageAiTaskRoutes::class)
            ->mountTableAction('edit', $route)
            ->assertTableActionDataSet(['provider' => 'fake', 'model' => 'fake-model-1'])
            ->set('mountedActions.0.data.provider', 'openai')
            ->assertTableActionDataSet(['model' => 'gpt-5.4-nano'])
            ->assertSchemaComponentExists('model', checkComponentUsing: fn (Select $field): bool => $field->getOptions() === [
                'gpt-5.4-mini' => 'gpt-5.4-mini (disabled)',
                'gpt-5.4-nano' => 'gpt-5.4-nano',
                'gpt-6.3-astra' => 'gpt-6.3-astra (disabled)',
            ])
            ->set('mountedActions.0.data.model', 'gpt-5.4-mini')
            ->callMountedTableAction()
            ->assertHasTableActionErrors(['model'])
            ->set('mountedActions.0.data.model', 'fake-model-1')
            ->callMountedTableAction()
            ->assertHasTableActionErrors(['model'])
            ->set('mountedActions.0.data.model', 'gpt-5.4-nano')
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertSame(['openai', 'gpt-5.4-nano'], [$route->fresh()->provider, $route->fresh()->model]);
    }

    public function test_route_form_explains_a_provider_without_enabled_models(): void
    {
        $route = $this->openRoute();

        Livewire::test(ManageAiTaskRoutes::class)
            ->mountTableAction('edit', $route)
            ->set('mountedActions.0.data.provider', 'openai')
            ->assertTableActionDataSet(['model' => null])
            ->assertSchemaComponentExists('model', checkComponentUsing: fn (Select $field): bool => str_contains($field->toHtml(), 'All models of this provider are disabled.'))
            ->callMountedTableAction()
            ->assertHasTableActionErrors(['model' => 'required']);

        $this->assertSame('fake', $route->fresh()->provider);
    }

    public function test_route_fallback_model_follows_the_fallback_provider(): void
    {
        $route = $this->openRoute();

        Livewire::test(ManageAiTaskRoutes::class)
            ->mountTableAction('edit', $route)
            ->set('mountedActions.0.data.fallback_provider', 'openai')
            ->callMountedTableAction()
            ->assertHasTableActionErrors(['fallback_model' => 'required'])
            ->set('mountedActions.0.data.fallback_provider', 'fake')
            ->assertTableActionDataSet(['fallback_model' => 'fake-model-1'])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();
        $this->assertSame('fake-model-1', $route->fresh()->fallback_model);

        Livewire::test(ManageAiTaskRoutes::class)
            ->mountTableAction('edit', $route->fresh())
            ->set('mountedActions.0.data.fallback_provider', null)
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();
        $this->assertNull($route->fresh()->fallback_provider);
        $this->assertNull($route->fresh()->fallback_model);
    }

    public function test_route_limits_stay_editable_when_its_saved_model_is_disabled_or_unlisted(): void
    {
        $route = $this->openRoute();

        foreach (['gpt-5.4-mini', 'gpt-unlisted'] as $model) {
            $route->update(['provider' => 'openai', 'model' => $model]);
            Livewire::test(ManageAiTaskRoutes::class)
                ->mountTableAction('edit', $route)
                ->set('mountedActions.0.data.timeout_seconds', 45)
                ->callMountedTableAction()
                ->assertHasNoTableActionErrors();
            $this->assertSame([$model, 45], [$route->fresh()->model, $route->fresh()->timeout_seconds]);
        }
    }

    public function test_geo_models_are_chosen_from_the_enabled_models_of_each_provider(): void
    {
        $this->seed(AiSeeder::class);
        $this->actingAs($this->superAdmin());
        Filament::setCurrentPanel('admin');

        // The defaults are disabled paid models; they must never block saving, above all the kill switch.
        Livewire::test(AiSettingsPage::class)
            ->assertSet('data.model_openai', 'gpt-5.4-mini')
            ->assertSchemaComponentExists('model_openai', 'form', fn (Select $field): bool => $field->getOptions() === [
                'gpt-5.4-mini' => 'gpt-5.4-mini (disabled)',
                'gpt-5.4-nano' => 'gpt-5.4-nano (disabled)',
                'gpt-6.3-astra' => 'gpt-6.3-astra (disabled)',
            ])
            ->set('data.kill_switch', true)
            ->call('save')
            ->assertHasNoErrors()
            ->set('data.model_openai', 'gpt-5.4-nano')
            ->call('save')
            ->assertHasErrors(['data.model_openai'])
            ->set('data.model_openai', 'claude-haiku-5-5')
            ->call('save')
            ->assertHasErrors(['data.model_openai']);
        $this->assertTrue(app(AiSettings::class)->killSwitchEnabled());
        $this->assertSame('gpt-5.4-mini', app(AiSettings::class)->geoModel('openai'));

        AiModel::query()->where('model', 'gpt-5.4-nano')->update(['is_enabled' => true]);
        Livewire::test(AiSettingsPage::class)
            ->set('data.model_openai', 'gpt-5.4-nano')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('gpt-5.4-nano', app(AiSettings::class)->geoModel('openai'));
    }

    private function openRoute(): AiTaskRoute
    {
        $this->seed(AiSeeder::class);
        $this->actingAs($this->superAdmin());
        Filament::setCurrentPanel('admin');

        return AiTaskRoute::query()->where('task_type', 'business_summary')->firstOrFail();
    }
}
