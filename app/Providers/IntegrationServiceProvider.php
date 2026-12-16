<?php

namespace App\Providers;

use App\Modules\Ai\AiCostEstimator;
use App\Modules\Ai\AiModelRouter;
use App\Modules\Billing\Contracts\InvoiceProviderInterface;
use App\Modules\Billing\Contracts\PaymentProviderInterface;
use App\Modules\Billing\Fakes\FakeInvoiceProvider;
use App\Modules\Billing\Fakes\FakePaymentProvider;
use App\Modules\Integrations\Contracts\AiProviderInterface;
use App\Modules\Integrations\Contracts\BusinessDataProviderInterface;
use App\Modules\Integrations\Contracts\CompetitorDiscoveryProviderInterface;
use App\Modules\Integrations\Contracts\PerformanceProviderInterface;
use App\Modules\Integrations\Contracts\SearchProviderInterface;
use App\Modules\Integrations\Contracts\WebsiteAuditProviderInterface;
use App\Modules\Integrations\Fakes\FakeAiProvider;
use App\Modules\Integrations\Fakes\FakeBusinessDataProvider;
use App\Modules\Integrations\Fakes\FakePerformanceProvider;
use App\Modules\Integrations\Fakes\FakeSearchProvider;
use App\Modules\Integrations\Fakes\FakeWebsiteAuditProvider;
use App\Modules\Integrations\Providers\DataForSeoSearchProvider;
use App\Modules\Integrations\Providers\GooglePlacesBusinessDataProvider;
use App\Modules\Integrations\Providers\ListingsCompetitorDiscovery;
use App\Modules\Integrations\Providers\NativeWebsiteAuditProvider;
use App\Modules\Integrations\Providers\PageSpeedPerformanceProvider;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use LogicException;

/**
 * Binds provider interfaces to implementations selected in config/visilumo.php.
 * Adding a real provider = implement the interface + add it to DRIVERS. Nothing else changes.
 * Paid drivers are never bound in the testing environment: tests must use fakes or Http::fake.
 */
class IntegrationServiceProvider extends ServiceProvider
{
    /** @var array<string, array{0: class-string, 1: array<string, class-string>}> */
    private const DRIVERS = [
        'ai' => [AiProviderInterface::class, ['fake' => FakeAiProvider::class]],
        'search' => [SearchProviderInterface::class, ['fake' => FakeSearchProvider::class, 'dataforseo' => DataForSeoSearchProvider::class]],
        'business_data' => [BusinessDataProviderInterface::class, ['fake' => FakeBusinessDataProvider::class, 'google_places' => GooglePlacesBusinessDataProvider::class]],
        'website_audit' => [WebsiteAuditProviderInterface::class, ['fake' => FakeWebsiteAuditProvider::class, 'native' => NativeWebsiteAuditProvider::class]],
        'performance' => [PerformanceProviderInterface::class, ['fake' => FakePerformanceProvider::class, 'pagespeed' => PageSpeedPerformanceProvider::class]],
        'payment' => [PaymentProviderInterface::class, ['fake' => FakePaymentProvider::class]],
        'invoice' => [InvoiceProviderInterface::class, ['fake' => FakeInvoiceProvider::class]],
    ];

    /** Drivers that make no paid calls. */
    private const FREE_DRIVERS = ['fake', 'native'];

    public function register(): void
    {
        foreach (self::DRIVERS as $key => [$interface, $implementations]) {
            $this->app->singleton($interface, function ($app) use ($key, $implementations) {
                $driver = config("visilumo.providers.{$key}", 'fake');

                if (! isset($implementations[$driver])) {
                    throw new InvalidArgumentException("Provider driver [{$driver}] for [{$key}] is not implemented.");
                }

                if (! in_array($driver, self::FREE_DRIVERS, true) && $app->environment('testing')) {
                    throw new LogicException("Paid provider driver [{$driver}] cannot be used in the testing environment.");
                }

                return $app->make($implementations[$driver]);
            });
        }

        // Phase 3 AI: the fake is a singleton so tests can script it; routers and price caches live per request/job.
        $this->app->singleton(FakeAiProvider::class);
        $this->app->scoped(AiModelRouter::class);
        $this->app->scoped(AiCostEstimator::class);

        // Discovery composes whichever business-data provider is bound.
        $this->app->singleton(CompetitorDiscoveryProviderInterface::class, ListingsCompetitorDiscovery::class);
    }
}
