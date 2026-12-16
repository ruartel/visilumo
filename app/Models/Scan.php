<?php

namespace App\Models;

use App\Enums\ScanStatus;
use App\Enums\ScanTrigger;
use App\Enums\ScanType;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Scan extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'business_id', 'previous_scan_id', 'requested_by', 'type', 'trigger', 'status', 'progress', 'dedup_key',
        'active_lock', 'input', 'result', 'score', 'score_breakdown', 'score_model_version', 'error', 'attempts',
        'estimated_cost_micros', 'cost_micros', 'quota_consumed', 'started_at', 'finished_at', 'current_step', 'scope', 'coverage',
        'batch_id',
    ];

    protected function casts(): array
    {
        return [
            'type' => ScanType::class,
            'trigger' => ScanTrigger::class,
            'status' => ScanStatus::class,
            'progress' => 'integer',
            'input' => 'array',
            'result' => 'array',
            'score' => 'integer',
            'score_breakdown' => 'array',
            'estimated_cost_micros' => 'integer',
            'scope' => 'array',
            'coverage' => 'integer',
            'cost_micros' => 'integer',
            'quota_consumed' => 'boolean',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<Scan, $this> */
    public function previous(): BelongsTo
    {
        return $this->belongsTo(Scan::class, 'previous_scan_id');
    }

    /** @return HasMany<ScanStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(ScanStep::class)->orderBy('position');
    }

    /** @return HasMany<SearchQuery, $this> */
    public function searchQueries(): HasMany
    {
        return $this->hasMany(SearchQuery::class);
    }

    /** The business's own website audit (competitor audits have competitor_id set). */
    public function websiteAudit(): HasOne
    {
        return $this->hasOne(WebsiteAudit::class)->whereNull('competitor_id');
    }

    /** @return HasMany<PerformanceAudit, $this> */
    public function performanceAudits(): HasMany
    {
        return $this->hasMany(PerformanceAudit::class);
    }

    /** @return HasMany<ScanResult, $this> */
    public function results(): HasMany
    {
        return $this->hasMany(ScanResult::class);
    }

    /** @return HasMany<ScanFinding, $this> */
    public function findings(): HasMany
    {
        return $this->hasMany(ScanFinding::class);
    }

    /** @return HasOne<BusinessScore, $this> */
    public function businessScore(): HasOne
    {
        return $this->hasOne(BusinessScore::class);
    }

    /** @return HasMany<CompetitorSnapshot, $this> */
    public function competitorSnapshots(): HasMany
    {
        return $this->hasMany(CompetitorSnapshot::class);
    }

    /** Value of a scope setting resolved when the scan started (plan limits + scan profile). */
    public function scopeValue(string $key, mixed $default = null): mixed
    {
        return data_get($this->scope, $key, $default);
    }

    /** @return HasMany<Competitor, $this> */
    public function discoveredCompetitors(): HasMany
    {
        return $this->hasMany(Competitor::class, 'discovered_in_scan_id');
    }

    /** @return HasMany<ApiUsageLog, $this> */
    public function apiUsage(): HasMany
    {
        return $this->hasMany(ApiUsageLog::class);
    }
}
