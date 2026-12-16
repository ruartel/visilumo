<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ActionPlan extends Model
{
    use BelongsToOrganization;

    protected $table = 'action_plans';

    protected $fillable = ['business_id', 'business_intelligence_report_id', 'created_by', 'version', 'status', 'horizon_days', 'locale', 'generated_at'];

    protected function casts(): array
    {
        return [
            'generated_at' => 'datetime',
            'horizon_days' => 'integer',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }
}
