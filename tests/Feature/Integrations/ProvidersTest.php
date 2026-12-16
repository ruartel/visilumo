<?php

namespace Tests\Feature\Integrations;

use App\Enums\BillingInterval;
use App\Enums\DataProvenance;
use App\Enums\SearchResultType;
use App\Models\ApiUsageLog;
use App\Models\ProviderSetting;
use App\Modules\Billing\Contracts\InvoiceProviderInterface;
use App\Modules\Billing\Contracts\PaymentProviderInterface;
use App\Modules\Billing\Data\CheckoutRequest;
use App\Modules\Billing\Data\InvoiceDocumentRequest;
use App\Modules\Billing\Data\InvoiceLine;
use App\Modules\Billing\Enums\AccountingDocumentType;
use App\Modules\Billing\Exceptions\InvalidWebhookSignature;
use App\Modules\Billing\Fakes\FakeInvoiceProvider;
use App\Modules\Billing\Fakes\FakePaymentProvider;
use App\Modules\Integrations\Contracts\AiProviderInterface;
use App\Modules\Integrations\Contracts\BusinessDataProviderInterface;
use App\Modules\Integrations\Contracts\SearchProviderInterface;
use App\Modules\Integrations\Contracts\WebsiteAuditProviderInterface;
use App\Modules\Integrations\Data\AiRequest;
use App\Modules\Integrations\Data\BusinessLookup;
use App\Modules\Integrations\Data\SearchRequest;
use App\Modules\Integrations\Data\WebsiteAuditRequest;
use App\Modules\Integrations\Exceptions\ApiCallBlocked;
use App\Modules\Integrations\Fakes\FakeAiProvider;
use App\Modules\Integrations\Support\ApiCostGuard;
use App\Modules\Settings\SystemSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class ProvidersTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_provider_interfaces_resolve_to_fakes_by_default(): void
    {
        $this->assertInstanceOf(FakeAiProvider::class, app(AiProviderInterface::class));
        $this->assertSame('fake_search', app(SearchProviderInterface::class)->key());
        $this->assertSame('fake_business_data', app(BusinessDataProviderInterface::class)->key());
        $this->assertSame('fake_website_audit', app(WebsiteAuditProviderInterface::class)->key());
        $this->assertInstanceOf(FakePaymentProvider::class, app(PaymentProviderInterface::class));
        $this->assertInstanceOf(FakeInvoiceProvider::class, app(InvoiceProviderInterface::class));
    }

    public function test_unknown_driver_fails_fast_instead_of_calling_a_real_api(): void
    {
        config(['visilumo.providers.ai' => 'openai']);
        app()->forgetInstance(AiProviderInterface::class);

        $this->expectException(InvalidArgumentException::class);
        app(AiProviderInterface::class);
    }

    public function test_fake_outputs_are_marked_simulated_and_usage_is_recorded(): void
    {
        $ai = app(AiProviderInterface::class)->generate(new AiRequest('test', 'Summarize.', ['website' => 'Hello'], 'en'));
        $search = app(SearchProviderInterface::class)->search(new SearchRequest('dentist haifa'));
        $places = app(BusinessDataProviderInterface::class)->findBusinesses(new BusinessLookup('Demo', 'Haifa'));
        $reviews = app(BusinessDataProviderInterface::class)->getReviews($places[0]->providerId);
        $audit = app(WebsiteAuditProviderInterface::class)->audit(new WebsiteAuditRequest('https://demo.example.com'));

        $this->assertSame(DataProvenance::Simulated, $ai->provenance);
        $this->assertStringContainsString('SIMULATED', $ai->text);
        $this->assertSame(DataProvenance::Simulated, $search->provenance);
        $this->assertCount(20, $search->ofType(SearchResultType::Organic), 'Fake returns organic results up to the requested depth (default 20).');
        $this->assertSame(DataProvenance::Simulated, $places[0]->provenance);
        $this->assertSame(DataProvenance::Simulated, $reviews->provenance);
        foreach ($reviews->reviews as $review) {
            $this->assertStringContainsString('[Simulated review]', $review->text);
        }
        $this->assertSame(DataProvenance::Simulated, $audit->provenance);

        $this->assertSame(5, ApiUsageLog::count());
        $this->assertSame(0, (int) ApiUsageLog::sum('cost_micros'));
    }

    public function test_search_results_are_deterministic_and_position_is_never_guessed(): void
    {
        $provider = app(SearchProviderInterface::class);
        $a = $provider->search(new SearchRequest('pizza'));
        $b = $provider->search(new SearchRequest('pizza'));

        $this->assertEquals($a->items, $b->items);
        $this->assertSame(1, $a->positionOf($a->ofType(SearchResultType::Organic)[0]->domain));
        $this->assertNull($a->positionOf('not-in-results.example.org'));
    }

    public function test_fake_website_audit_refuses_unsafe_urls(): void
    {
        $report = app(WebsiteAuditProviderInterface::class)->audit(new WebsiteAuditRequest('http://127.0.0.1/'));

        $this->assertSame('blocked', $report->status);
        $this->assertSame('unsafe_url', $report->error);
        $this->assertSame([], $report->pages);
        $this->assertSame(0, ApiUsageLog::count());
    }

    public function test_cost_guard_blocks_calls_when_kill_switch_is_active(): void
    {
        app(SystemSettings::class)->set(SystemSettings::API_KILL_SWITCH, true);

        $this->expectExceptionMessage('kill switch');
        app(ApiCostGuard::class)->ensureAllowed('openai');
    }

    public function test_cost_guard_blocks_disabled_provider(): void
    {
        ProviderSetting::create(['provider' => 'openai', 'is_enabled' => false]);

        $this->expectException(ApiCallBlocked::class);
        app(ApiCostGuard::class)->ensureAllowed('openai');
    }

    public function test_cost_guard_requires_paid_apis_to_be_enabled_explicitly(): void
    {
        ProviderSetting::create(['provider' => 'dataforseo', 'is_enabled' => true]);
        $guard = app(ApiCostGuard::class);

        config(['visilumo.paid_apis_enabled' => false]);
        try {
            $guard->ensureAllowed('dataforseo');
            $this->fail('Paid APIs must be off by default.');
        } catch (ApiCallBlocked $e) {
            $this->assertSame('paid_apis_disabled', $e->reason);
        }

        config(['visilumo.paid_apis_enabled' => true]);
        $guard->ensureAllowed('dataforseo');

        // No provider_settings row = disabled.
        $this->expectException(ApiCallBlocked::class);
        $guard->ensureAllowed('google_places');
    }

    public function test_fake_payment_checkout_is_idempotent(): void
    {
        $provider = app(PaymentProviderInterface::class);
        $request = new CheckoutRequest(1, 'pro', BillingInterval::Monthly, 7900, 'ILS', 'idem-123', 'https://x.example.com/ok', 'https://x.example.com/cancel', 'a@example.com');

        $this->assertSame($provider->createCheckout($request)->providerSessionId, $provider->createCheckout($request)->providerSessionId);
    }

    public function test_fake_payment_webhook_signature_is_verified(): void
    {
        $provider = app(PaymentProviderInterface::class);
        $body = json_encode(['id' => 'evt_1', 'type' => 'payment.succeeded', 'payment_id' => 'pay_1', 'amount_minor' => 7900, 'currency' => 'ILS']);

        $event = $provider->parseWebhook($body, ['X-Fake-Signature' => FakePaymentProvider::sign($body)]);
        $this->assertSame(7900, $event->amountMinor);

        $this->expectException(InvalidWebhookSignature::class);
        $provider->parseWebhook($body, ['X-Fake-Signature' => 'forged']);
    }

    public function test_fake_invoice_provider_never_issues_duplicate_documents(): void
    {
        $provider = app(InvoiceProviderInterface::class);
        $request = new InvoiceDocumentRequest(
            'payment-pay_1', AccountingDocumentType::TaxInvoiceReceipt,
            'Demo Ltd', '512345678', 'billing@example.com',
            [new InvoiceLine('Pro plan', 7900)], 7900, 'ILS', 'pay_1',
        );

        $first = $provider->createDocument($request);
        $second = $provider->createDocument($request);

        $this->assertSame($first->documentNumber, $second->documentNumber);
    }
}
