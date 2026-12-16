<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiPromptVersion extends Model
{
    protected $table = 'ai_prompt_versions';

    protected $fillable = ['ai_prompt_id', 'version', 'status', 'system_instructions', 'user_template', 'allowed_variables', 'output_schema', 'locale', 'assigned_model', 'change_note', 'created_by', 'published_at'];

    protected function casts(): array
    {
        return [
            'allowed_variables' => 'array',
            'output_schema' => 'array',
            'published_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<AiPrompt, $this> */
    public function prompt(): BelongsTo
    {
        return $this->belongsTo(AiPrompt::class, 'ai_prompt_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
