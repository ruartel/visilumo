<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiTaskRoute extends Model
{
    protected $table = 'ai_task_routes';

    protected $fillable = ['task_type', 'provider', 'model', 'fallback_provider', 'fallback_model', 'max_input_tokens', 'max_output_tokens', 'temperature', 'timeout_seconds', 'max_retries', 'max_validation_retries', 'max_cost_micros', 'web_search', 'is_enabled'];

    protected function casts(): array
    {
        return [
            'temperature' => 'float',
            'web_search' => 'boolean',
            'is_enabled' => 'boolean',
            'max_input_tokens' => 'integer',
            'max_output_tokens' => 'integer',
            'timeout_seconds' => 'integer',
            'max_retries' => 'integer',
            'max_validation_retries' => 'integer',
            'max_cost_micros' => 'integer',
        ];
    }
}
