<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiExecution extends Model
{
    protected $table = 'ai_executions';

    protected $fillable = ['organization_id', 'business_id', 'user_id', 'scan_id', 'task_type', 'provider', 'model', 'ai_prompt_version_id', 'context_hash', 'dedup_key', 'status', 'attempts', 'used_fallback', 'web_search', 'input_tokens', 'output_tokens', 'cached_tokens', 'web_search_calls', 'estimated_cost_micros', 'cost_micros', 'duration_ms', 'error_code', 'validation_errors', 'output', 'reused_execution_id'];

    protected function casts(): array
    {
        return [
            'used_fallback' => 'boolean',
            'web_search' => 'boolean',
            'validation_errors' => 'array',
            'output' => 'array',
            'cost_micros' => 'integer',
            'estimated_cost_micros' => 'integer',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<AiPromptVersion, $this> */
    public function promptVersion(): BelongsTo
    {
        return $this->belongsTo(AiPromptVersion::class, 'ai_prompt_version_id');
    }
}
