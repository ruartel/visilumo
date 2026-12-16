<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecommendationEvidence extends Model
{
    use BelongsToOrganization;

    protected $table = 'recommendation_evidence';

    protected $fillable = ['recommendation_id', 'evidence_key', 'source', 'label', 'value', 'availability', 'scan_result_id', 'scan_finding_id', 'collected_at'];

    protected function casts(): array
    {
        return [
            'value' => 'json',
            'collected_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Recommendation, $this> */
    public function recommendation(): BelongsTo
    {
        return $this->belongsTo(Recommendation::class);
    }
}
