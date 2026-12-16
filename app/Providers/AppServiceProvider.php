<?php

namespace App\Providers;

use App\Http\Middleware\ResolveCurrentOrganization;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use App\Modules\Integrations\Support\UsageContext;
use App\Modules\Intelligence\Listeners\HandleScanFinished;
use App\Modules\Scans\Events\ScanFinished;
use App\Modules\Settings\SystemSettings;
use App\Support\Tenancy\TenantContext;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped: reset at the start of every request and every queued job.
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(UsageContext::class);
        $this->app->register(IntegrationServiceProvider::class);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // Admin-edited scoring/retention/audit settings (whitelisted keys only).
        if (! $this->app->runningUnitTests()) {
            $this->app->make(SystemSettings::class)->applyConfigOverrides();
        }

        // Re-apply locale and tenant resolution on Livewire update requests.
        Event::listen(ScanFinished::class, HandleScanFinished::class);

        Livewire::addPersistentMiddleware([SetLocale::class, ResolveCurrentOrganization::class]);

        RateLimiter::for('business-writes', function (Request $request) {
            return Limit::perMinute((int) config('visilumo.rate_limits.business_writes_per_minute', 30))
                ->by($request->user()?->getKey() ?: $request->ip());
        });

        RateLimiter::for('ai-actions', fn (Request $request) => Limit::perMinute((int) config('visilumo.rate_limits.ai_actions_per_minute', 10))
            ->by($request->user()?->getKey() ?: $request->ip()));

        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));

        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });
    }
}
