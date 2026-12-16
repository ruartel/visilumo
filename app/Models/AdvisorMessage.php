<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdvisorMessage extends Model
{
    use BelongsToOrganization;

    protected $table = 'advisor_messages';

    protected $fillable = ['advisor_conversation_id', 'role', 'content', 'evidence_ids', 'insufficient_data', 'status', 'ai_execution_id'];

    protected function casts(): array
    {
        return [
            'evidence_ids' => 'array',
            'insufficient_data' => 'boolean',
        ];
    }

    /** @return BelongsTo<AdvisorConversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AdvisorConversation::class, 'advisor_conversation_id');
    }
}
