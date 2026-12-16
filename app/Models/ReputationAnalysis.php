<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReputationAnalysis extends Model
{
    use BelongsToOrganization;

    protected $table = 'reputation_analyses';

    protected $fillable = ['business_id', 'business_intelligence_report_id', 'scan_id', 'ai_execution_id', 'status', 'locale', 'content', 'evidence_ids', 'sample_size', 'total_review_count', 'sample_collected_at', 'is_complete_history', 'error', 'generated_at'];

    protected function casts(): array
    {
        return [
            'content' => 'array',
            'evidence_ids' => 'array',
            'generated_at' => 'datetime',
            'sample_collected_at' => 'datetime',
            'is_complete_history' => 'boolean',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
