<?php

namespace App\Modules\Businesses;

use App\Enums\CompetitorStatus;
use App\Enums\Feature;
use App\Models\Business;
use App\Models\BusinessKeyword;
use App\Models\BusinessLocation;
use App\Models\Competitor;
use App\Models\Organization;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Billing\EntitlementService;
use App\Modules\Billing\Exceptions\FeatureLimitExceeded;
use App\Modules\Businesses\Data\BusinessData;
use App\Modules\Businesses\Data\KeywordData;
use App\Modules\Businesses\Data\LocationData;
use App\Modules\Discovery\Support\Normalizer;
use Illuminate\Support\Facades\DB;

class BusinessService
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly AuditLogger $audit,
    ) {}

    /** @throws FeatureLimitExceeded */
    public function create(Organization $organization, User $actor, BusinessData $data): Business
    {
        return DB::transaction(function () use ($organization, $actor, $data) {
            // Lock the organization row so two concurrent requests cannot both pass the limit check.
            Organization::query()->whereKey($organization->getKey())->lockForUpdate()->first();

            $this->entitlements->ensureAllowsAnother(
                $organization,
                Feature::MaxBusinesses,
                Business::withoutGlobalScopes()->where('organization_id', $organization->getKey())->whereNull('deleted_at')->count(),
            );

            $business = new Business($data->attributes());
            $business->organization_id = $organization->getKey();
            $business->created_by = $actor->getKey();
            $business->save();

            if ($data->primaryLocation) {
                $this->createLocation($business, $data->primaryLocation, isPrimary: true);
            }

            $this->audit->log('business.created', $business, ['name' => $business->name]);

            return $business;
        });
    }

    public function update(Business $business, BusinessData $data): Business
    {
        $business->fill($data->attributes());
        if ($business->isDirty('scan_frequency')) {
            $business->next_scan_at = null; // reschedule from the next scheduler run
        }
        $changed = array_keys($business->getDirty());
        $business->save();

        if ($data->primaryLocation) {
            $primary = $business->primaryLocation()->first();
            $primary
                ? $primary->update($data->primaryLocation->attributes())
                : $this->createLocation($business, $data->primaryLocation, isPrimary: true);
        }

        if ($changed) {
            $this->audit->log('business.updated', $business, ['fields' => $changed]);
        }

        return $business;
    }

    /** Permanently deletes the business and all its data (locations, keywords, competitors, scans). */
    public function delete(Business $business): void
    {
        $this->audit->log('business.deleted', $business, ['name' => $business->name]);
        $business->forceDelete();
    }

    /** @throws FeatureLimitExceeded */
    public function addLocation(Business $business, LocationData $data): BusinessLocation
    {
        $this->entitlements->ensureAllowsAnother(
            $business->organization,
            Feature::MaxLocationsPerBusiness,
            $business->locations()->count(),
        );

        return $this->createLocation($business, $data, isPrimary: ! $business->locations()->exists());
    }

    /** @throws FeatureLimitExceeded */
    public function addKeyword(Business $business, KeywordData|string $data, ?string $locale = null): BusinessKeyword
    {
        $data = is_string($data) ? new KeywordData($data, locale: $locale) : $data;
        $keyword = $this->normalizeKeyword($data->keyword);

        $this->entitlements->ensureAllowsAnother(
            $business->organization,
            Feature::MaxKeywordsPerBusiness,
            $business->keywords()->count(),
        );

        $locale = $data->locale ?? $business->locale;
        $existing = $business->keywords()->where('keyword', $keyword)->where('locale', $locale)->first();
        if ($existing) {
            return $existing;
        }

        $model = new BusinessKeyword([
            'keyword' => $keyword,
            'locale' => $locale,
            'is_active' => true,
            'intent' => $data->intent,
            'device' => in_array($data->device, KeywordData::DEVICES, true) ? $data->device : 'mobile',
            'priority' => in_array($data->priority, KeywordData::PRIORITIES, true) ? $data->priority : 2,
            'location' => $data->location,
            'source' => $data->source,
        ]);
        $model->business()->associate($business);
        $model->organization_id = $business->organization_id;
        $model->save();

        $this->audit->log('business.keyword_added', $business, ['keyword' => $keyword]);

        return $model;
    }

    /** Paused keywords stay in the list (and count towards the plan limit) but are not scanned. */
    public function setKeywordActive(BusinessKeyword $keyword, bool $active): void
    {
        $keyword->update(['is_active' => $active]);
        $this->audit->log($active ? 'business.keyword_resumed' : 'business.keyword_paused', $keyword->business, ['keyword' => $keyword->keyword]);
    }

    public function removeKeyword(BusinessKeyword $keyword): void
    {
        $this->audit->log('business.keyword_removed', $keyword->business, ['keyword' => $keyword->keyword]);
        $keyword->delete();
    }

    /** @throws FeatureLimitExceeded */
    public function addCompetitor(Business $business, string $name, ?string $websiteUrl = null): Competitor
    {
        $organization = $business->organization;

        if (! $this->entitlements->enabled($organization, Feature::CompetitorMonitoring)) {
            throw new FeatureLimitExceeded(Feature::CompetitorMonitoring, 0);
        }

        $this->entitlements->ensureAllowsAnother(
            $organization,
            Feature::MaxCompetitorsPerBusiness,
            $business->activeCompetitors()->count(),
        );

        $competitor = new Competitor(['name' => trim($name), 'website_url' => $websiteUrl, 'domain' => Normalizer::domain($websiteUrl), 'source' => 'manual', 'status' => CompetitorStatus::Active, 'monitoring_enabled' => true, 'confirmed_at' => now()]);
        $competitor->business()->associate($business);
        $competitor->organization_id = $business->organization_id;
        $competitor->save();

        $this->audit->log('business.competitor_added', $business, ['competitor' => $competitor->name]);

        return $competitor;
    }

    /**
     * Start tracking a competitor that a scan suggested. Same plan rules as adding one manually.
     *
     * @throws FeatureLimitExceeded
     */
    public function acceptCompetitor(Competitor $competitor): Competitor
    {
        $business = $competitor->business;
        $organization = $business->organization;

        if (! $this->entitlements->enabled($organization, Feature::CompetitorMonitoring)) {
            throw new FeatureLimitExceeded(Feature::CompetitorMonitoring, 0);
        }

        return DB::transaction(function () use ($competitor, $business, $organization) {
            Organization::query()->whereKey($organization->getKey())->lockForUpdate()->first();
            $this->entitlements->ensureAllowsAnother($organization, Feature::MaxCompetitorsPerBusiness, $business->activeCompetitors()->count());

            $competitor->forceFill(['status' => CompetitorStatus::Active, 'is_active' => true, 'monitoring_enabled' => true, 'confirmed_at' => now(), 'rejected_at' => null])->save();
            $this->audit->log('business.competitor_accepted', $business, ['competitor' => $competitor->name]);

            return $competitor;
        });
    }

    public function dismissCompetitor(Competitor $competitor): Competitor
    {
        $competitor->forceFill(['status' => CompetitorStatus::Dismissed, 'is_active' => false, 'monitoring_enabled' => false, 'rejected_at' => now()])->save();
        $this->audit->log('business.competitor_dismissed', $competitor->business, ['competitor' => $competitor->name]);

        return $competitor;
    }

    /** Keeps a confirmed competitor but stops (or resumes) collecting its metrics in future scans. */
    public function setCompetitorMonitoring(Competitor $competitor, bool $enabled): Competitor
    {
        if ($competitor->status !== CompetitorStatus::Active) {
            return $competitor;
        }
        $competitor->forceFill(['monitoring_enabled' => $enabled])->save();
        $this->audit->log('business.competitor_monitoring', $competitor->business, ['competitor' => $competitor->name, 'enabled' => $enabled]);

        return $competitor;
    }

    private function createLocation(Business $business, LocationData $data, bool $isPrimary): BusinessLocation
    {
        $location = new BusinessLocation($data->attributes() + ['is_primary' => $isPrimary]);
        $location->business()->associate($business);
        $location->organization_id = $business->organization_id;
        $location->save();

        return $location;
    }

    private function normalizeKeyword(string $keyword): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', strip_tags($keyword)) ?? ''));
    }
}
