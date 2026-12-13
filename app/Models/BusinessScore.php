<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Visibility score history (one row per scored scan). */
class BusinessScore extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['business_id', 'scan_id', 'score', 'coverage', 'components', 'simulated', 'model_version'];

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'coverage' => 'integer',
            'components' => 'array',
            'simulated' => 'boolean',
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
}
