<?php

namespace App\Models;

use App\Enums\ContentType;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GeneratedContent extends Model
{
    use BelongsToOrganization;

    protected $table = 'generated_contents';

    protected $fillable = ['business_id', 'user_id', 'parent_id', 'ai_execution_id', 'content_type', 'locale', 'input', 'content', 'notes', 'status', 'edited_at'];

    protected function casts(): array
    {
        return [
            'content_type' => ContentType::class,
            'input' => 'array',
            'notes' => 'array',
            'edited_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
