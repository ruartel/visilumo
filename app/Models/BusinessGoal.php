<?php

namespace App\Models;

use App\Enums\BusinessGoalType;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessGoal extends Model
{
    use BelongsToOrganization;

    protected $table = 'business_goals';

    protected $fillable = ['business_id', 'goal', 'priority', 'notes'];

    protected function casts(): array
    {
        return [
            'goal' => BusinessGoalType::class,
            'priority' => 'integer',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
