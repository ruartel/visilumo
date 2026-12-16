<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Visilumo Score history: one row per scored scan, with per-category breakdowns. */
class BusinessScore extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['business_id', 'scan_id', 'overall', 'coverage', 'is_partial', 'simulated', 'version', 'weights', 'computed_at'];

    protected function casts(): array
    {
        return [
            'overall' => 'integer',
            'coverage' => 'integer',
            'is_partial' => 'boolean',
            'simulated' => 'boolean',
            'weights' => 'array',
            'computed_at' => 'datetime',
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

    /** @return HasMany<ScoreBreakdown, $this> */
    public function breakdowns(): HasMany
    {
        return $this->hasMany(ScoreBreakdown::class);
    }
}
