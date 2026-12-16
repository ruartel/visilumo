<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessPreference extends Model
{
    use BelongsToOrganization;

    protected $table = 'business_preferences';

    protected $fillable = ['business_id', 'budget_range', 'weekly_time', 'tech_level', 'channels', 'target_audience', 'main_services', 'growth_areas'];

    protected function casts(): array
    {
        return [
            'channels' => 'array',
            'main_services' => 'array',
            'growth_areas' => 'array',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
