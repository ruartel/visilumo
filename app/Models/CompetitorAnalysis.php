<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompetitorAnalysis extends Model
{
    use BelongsToOrganization;

    protected $table = 'competitor_analyses';

    protected $fillable = ['business_id', 'business_intelligence_report_id', 'scan_id', 'ai_execution_id', 'status', 'locale', 'content', 'evidence_ids', 'competitors_compared', 'error', 'generated_at'];

    protected function casts(): array
    {
        return [
            'content' => 'array',
            'evidence_ids' => 'array',
            'generated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
