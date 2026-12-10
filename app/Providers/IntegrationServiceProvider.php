<?php

namespace App\Providers;

use App\Modules\Billing\Contracts\InvoiceProviderInterface;
use App\Modules\Billing\Contracts\PaymentProviderInterface;
use App\Modules\Billing\Fakes\FakeInvoiceProvider;
use App\Modules\Billing\Fakes\FakePaymentProvider;
use App\Modules\Integrations\Contracts\AiProviderInterface;
use App\Modules\Integrations\Contracts\BusinessDataProviderInterface;
use App\Modules\Integrations\Contracts\SearchProviderInterface;
use App\Modules\Integrations\Contracts\WebsiteAuditProviderInterface;
use App\Modules\Integrations\Fakes\FakeAiProvider;
use App\Modules\Integrations\Fakes\FakeBusinessDataProvider;
use App\Modules\Integrations\Fakes\FakeSearchProvider;
use App\Modules\Integrations\Fakes\FakeWebsiteAuditProvider;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

/**
 * Binds provider interfaces to implementations selected in config/visibora.php.
 * Adding a real provider = implement the interface + add it to DRIVERS. Nothing else changes.
 */
class IntegrationServiceProvider extends ServiceProvider
{
    /** @var array<string, array{0: class-string, 1: array<string, class-string>}> */
    private const DRIVERS = [
        'ai' => [AiProviderInterface::class, ['fake' => FakeAiProvider::class]],
        'search' => [SearchProviderInterface::class, ['fake' => FakeSearchProvider::class]],
        'business_data' => [BusinessDataProviderInterface::class, ['fake' => FakeBusinessDataProvider::class]],
        'website_audit' => [WebsiteAuditProviderInterface::class, ['fake' => FakeWebsiteAuditProvider::class]],
        'payment' => [PaymentProviderInterface::class, ['fake' => FakePaymentProvider::class]],
        'invoice' => [InvoiceProviderInterface::class, ['fake' => FakeInvoiceProvider::class]],
    ];

    public function register(): void
    {
        foreach (self::DRIVERS as $key => [$interface, $implementations]) {
            $this->app->singleton($interface, function ($app) use ($key, $implementations) {
                $driver = config("visibora.providers.{$key}", 'fake');

                if (! isset($implementations[$driver])) {
                    throw new InvalidArgumentException("Provider driver [{$driver}] for [{$key}] is not implemented.");
                }

                return $app->make($implementations[$driver]);
            });
        }
    }
}
