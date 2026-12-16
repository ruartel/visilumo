<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Budget counter for one scope and period. Updated only by ApiBudgetService with atomic statements. */
class ApiBudget extends Model
{
    protected $fillable = ['scope', 'scope_id', 'period', 'period_key', 'limit_micros', 'reserved_micros', 'spent_micros', 'requests'];

    protected function casts(): array
    {
        return [
            'scope_id' => 'integer',
            'limit_micros' => 'integer',
            'reserved_micros' => 'integer',
            'spent_micros' => 'integer',
            'requests' => 'integer',
        ];
    }

    public function remainingMicros(): ?int
    {
        return $this->limit_micros === null ? null : max(0, $this->limit_micros - $this->reserved_micros - $this->spent_micros);
    }
}
