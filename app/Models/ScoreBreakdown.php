<?php

namespace App\Models;

use App\Enums\ScoreCategory;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Score of one category. score NULL = no data (excluded, never treated as 0). */
class ScoreBreakdown extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['business_score_id', 'category', 'score', 'weight', 'coverage', 'inputs'];

    protected function casts(): array
    {
        return [
            'category' => ScoreCategory::class,
            'score' => 'integer',
            'weight' => 'integer',
            'coverage' => 'integer',
            'inputs' => 'array',
        ];
    }

    /** @return BelongsTo<BusinessScore, $this> */
    public function businessScore(): BelongsTo
    {
        return $this->belongsTo(BusinessScore::class);
    }
}
