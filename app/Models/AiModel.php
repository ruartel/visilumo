<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiModel extends Model
{
    protected $table = 'ai_models';

    protected $fillable = ['provider', 'model', 'label', 'tier', 'is_enabled', 'input_micros_per_mtok', 'cached_input_micros_per_mtok', 'output_micros_per_mtok', 'web_search_micros_per_call', 'max_input_tokens', 'max_output_tokens', 'supports_structured_output', 'supports_web_search', 'supports_temperature', 'prices_checked_at', 'notes'];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'supports_structured_output' => 'boolean',
            'supports_web_search' => 'boolean',
            'supports_temperature' => 'boolean',
            'prices_checked_at' => 'date',
            'input_micros_per_mtok' => 'integer',
            'output_micros_per_mtok' => 'integer',
            'cached_input_micros_per_mtok' => 'integer',
            'web_search_micros_per_call' => 'integer',
            'max_input_tokens' => 'integer',
            'max_output_tokens' => 'integer',
        ];
    }
}
