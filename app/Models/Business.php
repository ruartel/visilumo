<?php

namespace App\Models;

use App\Enums\BusinessStatus;
use App\Enums\CompetitorStatus;
use App\Enums\OwnershipStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Modules\Discovery\Support\Normalizer;
use App\Modules\Integrations\Fakes\FakeBusinessDataProvider;
use Database\Factories\BusinessFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Business extends Model
{
    /** @use HasFactory<BusinessFactory> */
    use BelongsToOrganization, HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'alternative_names', 'category', 'description', 'services', 'service_areas', 'social_links',
        'has_physical_location', 'country_code', 'website_url', 'phone', 'email', 'google_place_id', 'locale',
        'status', 'onboarding_step', 'domain_aliases', 'scan_frequency',
    ];

    protected function casts(): array
    {
        return [
            'status' => BusinessStatus::class,
            'alternative_names' => 'array',
            'services' => 'array',
            'service_areas' => 'array',
            'social_links' => 'array',
            'has_physical_location' => 'boolean',
            'onboarding_step' => 'integer',
            'identity_match_score' => 'integer',
            'identity_confirmed_at' => 'datetime',
            'field_sources' => 'array',
            'ownership_status' => OwnershipStatus::class,
            'ownership_verified_at' => 'datetime',
            'latest_score' => 'integer',
            'last_scanned_at' => 'datetime',
            'domain_aliases' => 'array',
            'next_scan_at' => 'datetime',
            'is_demo' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<BusinessLocation, $this> */
    public function locations(): HasMany
    {
        return $this->hasMany(BusinessLocation::class);
    }

    /** @return HasOne<BusinessLocation, $this> */
    public function primaryLocation(): HasOne
    {
        return $this->hasOne(BusinessLocation::class)->where('is_primary', true);
    }

    /** @return HasMany<BusinessKeyword, $this> */
    public function keywords(): HasMany
    {
        return $this->hasMany(BusinessKeyword::class);
    }

    /** @return HasMany<Competitor, $this> */
    public function competitors(): HasMany
    {
        return $this->hasMany(Competitor::class);
    }

    /** @return HasMany<Scan, $this> */
    public function scans(): HasMany
    {
        return $this->hasMany(Scan::class);
    }

    /** @return HasMany<Competitor, $this> */
    public function activeCompetitors(): HasMany
    {
        return $this->hasMany(Competitor::class)->where('status', CompetitorStatus::Active->value);
    }

    /** @return HasMany<BusinessDiscoveryCandidate, $this> */
    public function discoveryCandidates(): HasMany
    {
        return $this->hasMany(BusinessDiscoveryCandidate::class);
    }

    /** Provider ID of the linked listing, or null when none is linked. A demo listing does not count on a real system. */
    public function linkedListingId(): ?string
    {
        $isDemo = $this->identity_provider === FakeBusinessDataProvider::KEY
            && (app()->isProduction() || config('visilumo.providers.business_data', 'fake') !== 'fake');

        return $isDemo ? null : $this->identity_provider_id;
    }

    /** The discovery candidate behind the linked listing, while it is still stored. */
    public function selectedCandidate(): ?BusinessDiscoveryCandidate
    {
        return $this->linkedListingId() === null ? null
            : $this->discoveryCandidates()->where('is_selected', true)->where('provider', $this->identity_provider)->first();
    }

    /** @return HasMany<BusinessScore, $this> */
    public function scores(): HasMany
    {
        return $this->hasMany(BusinessScore::class);
    }

    public function isOnboarding(): bool
    {
        return $this->status === BusinessStatus::Onboarding;
    }

    /** Registrable host of the website (lowercase, without "www."), or null. */
    public function domain(): ?string
    {
        return Normalizer::domain($this->website_url);
    }

    /** Where a field value came from: "user" or "provider". */
    public function fieldSource(string $field): string
    {
        return $this->field_sources[$field] ?? 'user';
    }

    /**
     * Every domain that counts as "the business" in search results: the website plus aliases.
     *
     * @return list<string>
     */
    public function ownedDomains(): array
    {
        return array_values(array_unique(array_filter(array_merge(
            [$this->domain()],
            array_map(fn ($d) => Normalizer::domain((string) $d), $this->domain_aliases ?? []),
        ))));
    }

    /** @return list<string> Official name plus alternative names. */
    public function allNames(): array
    {
        return array_values(array_unique(array_filter(array_merge([$this->name], $this->alternative_names ?? []))));
    }

    /** @return HasOne<BusinessScore, $this> */
    public function latestScore(): HasOne
    {
        return $this->hasOne(BusinessScore::class)->latestOfMany('computed_at');
    }

    /** @return HasMany<BusinessGoal, $this> */
    public function goals(): HasMany
    {
        return $this->hasMany(BusinessGoal::class);
    }

    /** @return HasOne<BusinessPreference, $this> */
    public function preference(): HasOne
    {
        return $this->hasOne(BusinessPreference::class);
    }

    /** @return HasMany<IntelligenceReport, $this> */
    public function intelligenceReports(): HasMany
    {
        return $this->hasMany(IntelligenceReport::class);
    }

    /** @return HasMany<Recommendation, $this> */
    public function recommendations(): HasMany
    {
        return $this->hasMany(Recommendation::class);
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** @return HasMany<GeoQuery, $this> */
    public function geoQueries(): HasMany
    {
        return $this->hasMany(GeoQuery::class);
    }

    /** @return HasMany<GeoRun, $this> */
    public function geoRuns(): HasMany
    {
        return $this->hasMany(GeoRun::class);
    }

    /** @return HasMany<GeoScore, $this> */
    public function geoScores(): HasMany
    {
        return $this->hasMany(GeoScore::class);
    }
}
