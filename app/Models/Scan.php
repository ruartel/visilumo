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
        'reserved_cost_micros', 'cost_micros', 'quota_consumed', 'started_at', 'finished_at',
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
            'reserved_cost_micros' => 'integer',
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

    /** @return HasMany<ScanKeywordResult, $this> */
    public function keywordResults(): HasMany
    {
        return $this->hasMany(ScanKeywordResult::class);
    }

    /** @return HasOne<WebsiteAudit, $this> */
    public function websiteAudit(): HasOne
    {
        return $this->hasOne(WebsiteAudit::class);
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
