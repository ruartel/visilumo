<?php

namespace Tests\Feature\Businesses;

use App\Enums\OrganizationRole;
use App\Livewire\KeywordManager;
use App\Models\Business;
use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BusinessManagementTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'מספרת דוגמה',
            'category' => 'Hair salon',
            'website_url' => 'salon-demo.example.com',
            'phone' => '03-1234567',
            'city' => 'תל אביב',
            'locale' => 'he',
        ], $overrides);
    }

    public function test_owner_can_create_business_with_primary_location(): void
    {
        [$owner, $org] = $this->createTenant();

        $response = $this->actingAs($owner)->post('/businesses', $this->payload());

        $business = Business::withoutGlobalScopes()->where('organization_id', $org->id)->first();
        $response->assertRedirect(route('businesses.show', $business));
        $this->assertSame('https://salon-demo.example.com', $business->website_url, 'Scheme is normalized.');
        $this->assertSame('תל אביב', $business->locations()->first()->city);
        $this->assertTrue($business->locations()->first()->is_primary);
        $this->assertDatabaseHas('audit_logs', ['action' => 'business.created', 'subject_id' => $business->id]);
    }

    public function test_free_plan_business_limit_is_enforced(): void
    {
        [$owner, $org] = $this->createTenant(Plan::FREE);
        Business::factory()->for($org)->create();

        $this->actingAs($owner)->post('/businesses', $this->payload())->assertSessionHas('error');

        $this->assertSame(1, Business::withoutGlobalScopes()->where('organization_id', $org->id)->count());
    }

    public function test_soft_deleted_businesses_do_not_count_toward_the_limit(): void
    {
        [$owner, $org] = $this->createTenant(Plan::FREE);
        Business::factory()->for($org)->create()->delete();

        $this->actingAs($owner)->post('/businesses', $this->payload())->assertSessionDoesntHaveErrors()->assertSessionMissing('error');
        $this->assertSame(1, Business::withoutGlobalScopes()->where('organization_id', $org->id)->whereNull('deleted_at')->count());
    }

    public static function unsafeUrls(): array
    {
        return [
            'localhost' => ['http://localhost/admin'],
            'loopback ip' => ['http://127.0.0.1/'],
            'private ip' => ['http://10.0.0.5/'],
            'metadata ip' => ['http://169.254.169.254/latest/meta-data'],
            'ipv6 loopback' => ['http://[::1]/'],
            'file scheme' => ['file:///etc/passwd'],
            'gopher scheme' => ['gopher://example.com/'],
            'credentials' => ['https://user:pass@example.com/'],
            'odd port' => ['https://example.com:8080/'],
            'internal tld' => ['https://db.internal/'],
            'single label' => ['http://intranet/'],
        ];
    }

    #[DataProvider('unsafeUrls')]
    public function test_unsafe_website_urls_are_rejected(string $url): void
    {
        [$owner] = $this->createTenant();

        $this->actingAs($owner)->post('/businesses', $this->payload(['website_url' => $url]))
            ->assertSessionHasErrors('website_url');
    }

    public function test_viewer_cannot_create_update_or_delete(): void
    {
        [, $org] = $this->createTenant(Plan::BUSINESS);
        $viewer = $this->addMember($org, OrganizationRole::Viewer);
        $business = Business::factory()->for($org)->create();

        $this->actingAs($viewer);
        $this->get('/businesses/create')->assertForbidden();
        $this->post('/businesses', $this->payload())->assertForbidden();
        $this->put("/businesses/{$business->id}", $this->payload())->assertForbidden();
        $this->delete("/businesses/{$business->id}")->assertForbidden();
        $this->get("/businesses/{$business->id}")->assertOk();
    }

    public function test_member_can_update_business(): void
    {
        [, $org] = $this->createTenant(Plan::BUSINESS);
        $member = $this->addMember($org, OrganizationRole::Member);
        $business = Business::factory()->for($org)->create();

        $this->actingAs($member)->put("/businesses/{$business->id}", $this->payload(['name' => 'Renamed', 'status' => 'paused']))
            ->assertRedirect(route('businesses.show', $business));

        $business->refresh();
        $this->assertSame('Renamed', $business->name);
        $this->assertSame('paused', $business->status->value);
    }

    public function test_services_are_edited_as_a_list_and_kept_when_the_field_is_not_sent(): void
    {
        [$owner, $org] = $this->createTenant(Plan::BUSINESS);
        $business = Business::factory()->for($org)->create();
        $url = "/businesses/{$business->id}";

        $this->actingAs($owner)->put($url, $this->payload(['services' => 'תספורת, צבע , תספורת']))->assertSessionHasNoErrors();
        $this->assertSame(['תספורת', 'צבע'], $business->fresh()->services);
        $this->get("{$url}/edit")->assertOk()->assertSee('תספורת, צבע');

        $this->put($url, $this->payload());
        $this->assertSame(['תספורת', 'צבע'], $business->fresh()->services);

        $this->put($url, $this->payload(['services' => '']));
        $this->assertNull($business->fresh()->services);
    }

    public function test_deleting_business_removes_all_related_data(): void
    {
        [$owner, $org] = $this->createTenant(Plan::BUSINESS);
        $this->actingAs($owner)->post('/businesses', $this->payload());
        $business = Business::withoutGlobalScopes()->where('organization_id', $org->id)->first();
        $this->actingAs($owner)->post("/businesses/{$business->id}/competitors", ['name' => 'Rival', 'website_url' => 'rival.example.com']);

        $this->actingAs($owner)->delete("/businesses/{$business->id}")->assertRedirect(route('businesses.index'));

        $this->assertDatabaseMissing('businesses', ['id' => $business->id]);
        $this->assertDatabaseMissing('business_locations', ['business_id' => $business->id]);
        $this->assertDatabaseMissing('competitors', ['business_id' => $business->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'business.deleted', 'subject_id' => $business->id]);
    }

    public function test_competitors_require_a_plan_with_competitor_monitoring(): void
    {
        [$owner, $org] = $this->createTenant(Plan::FREE);
        $business = Business::factory()->for($org)->create();

        $this->actingAs($owner)->post("/businesses/{$business->id}/competitors", ['name' => 'Rival'])->assertSessionHas('error');
        $this->assertSame(0, $business->competitors()->count());
    }

    public function test_keywords_can_be_added_and_removed_with_livewire_and_limit_applies(): void
    {
        [$owner, $org] = $this->createTenant(Plan::FREE); // 5 keywords per business
        $business = Business::factory()->for($org)->create();

        $this->actingAs($owner);
        $component = Livewire::test(KeywordManager::class, ['business' => $business]);

        foreach (['One', 'two', 'three', 'four', 'five'] as $kw) {
            $component->set('keyword', "  {$kw}   keyword ")->call('add')->assertHasNoErrors();
        }
        $this->assertSame(5, $business->keywords()->count());
        $this->assertDatabaseHas('business_keywords', ['keyword' => 'one keyword']);

        $component->set('keyword', 'six keyword')->call('add')->assertSet('limitError', fn ($v) => is_string($v));
        $this->assertSame(5, $business->keywords()->count());

        $first = $business->keywords()->first();
        $component->call('remove', $first->id);
        $this->assertSame(4, $business->keywords()->count());
    }

    public function test_viewer_cannot_add_keywords_via_livewire(): void
    {
        [, $org] = $this->createTenant(Plan::BUSINESS);
        $viewer = $this->addMember($org, OrganizationRole::Viewer);
        $business = Business::factory()->for($org)->create();

        $this->actingAs($viewer);
        Livewire::test(KeywordManager::class, ['business' => $business])
            ->set('keyword', 'sneaky')
            ->call('add')
            ->assertForbidden();

        $this->assertSame(0, $business->keywords()->count());
    }

    public function test_business_pages_render(): void
    {
        [$owner, $org] = $this->createTenant();
        $business = Business::factory()->for($org)->create(['name' => '<script>alert(1)</script>']);

        $this->actingAs($owner);
        $this->get('/dashboard')->assertOk();
        $this->get('/businesses')->assertOk();
        $this->get('/businesses/create')->assertOk();
        $this->get("/businesses/{$business->id}/edit")->assertOk();
        $this->get("/businesses/{$business->id}")
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }
}
