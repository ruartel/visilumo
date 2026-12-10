<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProviderSetting extends Model
{
    protected $fillable = ['provider', 'is_enabled', 'credentials', 'options', 'daily_budget_micros'];

    /** Credentials are encrypted at rest and must never be serialized to the frontend. */
    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'credentials' => 'encrypted:array',
            'options' => 'array',
            'daily_budget_micros' => 'integer',
        ];
    }
}
