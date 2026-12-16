<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class IntelligenceReport extends Model
{
    use BelongsToOrganization;

    protected $table = 'business_intelligence_reports';

    protected $fillable = ['business_id', 'scan_id', 'requested_by', 'status', 'depth', 'locale', 'version', 'context_hash', 'fingerprint', 'context', 'components', 'summary', 'sections', 'data_coverage', 'ai_execution_id', 'provider', 'model', 'prompt_version_id', 'quota_consumed', 'cost_micros', 'error', 'started_at', 'generated_at'];

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'components' => 'array',
            'sections' => 'array',
            'quota_consumed' => 'boolean',
            'started_at' => 'datetime',
            'generated_at' => 'datetime',
            'data_coverage' => 'integer',
            'cost_micros' => 'integer',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<Scan, $this> */
    public function scan(): BelongsTo
    {
        return $this->belongsTo(Scan::class);
    }

    /** @return HasMany<IntelligenceFinding, $this> */
    public function findings(): HasMany
    {
        return $this->hasMany(IntelligenceFinding::class, 'business_intelligence_report_id');
    }

    /** @return HasOne<CompetitorAnalysis, $this> */
    public function competitorAnalysis(): HasOne
    {
        return $this->hasOne(CompetitorAnalysis::class, 'business_intelligence_report_id');
    }

    /** @return HasOne<ReputationAnalysis, $this> */
    public function reputationAnalysis(): HasOne
    {
        return $this->hasOne(ReputationAnalysis::class, 'business_intelligence_report_id');
    }

    /** @return HasMany<BusinessOpportunity, $this> */
    public function opportunities(): HasMany
    {
        return $this->hasMany(BusinessOpportunity::class, 'business_intelligence_report_id');
    }
}
