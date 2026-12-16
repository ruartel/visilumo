<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiPrompt extends Model
{
    protected $table = 'ai_prompts';

    protected $fillable = ['key', 'name', 'description', 'task_type', 'published_version_id', 'is_active'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<AiPromptVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(AiPromptVersion::class);
    }

    /** @return BelongsTo<AiPromptVersion, $this> */
    public function publishedVersion(): BelongsTo
    {
        return $this->belongsTo(AiPromptVersion::class, 'published_version_id');
    }
}
