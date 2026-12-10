<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UsageCounter extends Model
{
    protected $fillable = ['organization_id', 'feature', 'period', 'used'];

    protected function casts(): array
    {
        return ['used' => 'integer'];
    }
}
