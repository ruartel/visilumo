<?php

namespace App\Models;

use App\Enums\Level;
use App\Enums\RecommendationPriority;
use App\Enums\TaskPhase;
use App\Enums\TaskStatus;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Task extends Model
{
    use BelongsToOrganization;

    protected $table = 'tasks';

    protected $fillable = ['business_id', 'action_plan_id', 'recommendation_id', 'fingerprint', 'title', 'description', 'steps', 'phase', 'priority', 'effort', 'due_date', 'due_date_user_set', 'status', 'notes', 'evidence_ids', 'verification_method', 'completion_source', 'completed_at', 'completed_by', 'verified_at'];

    protected function casts(): array
    {
        return [
            'phase' => TaskPhase::class,
            'status' => TaskStatus::class,
            'priority' => RecommendationPriority::class,
            'effort' => Level::class,
            'steps' => 'array',
            'evidence_ids' => 'array',
            'due_date' => 'date',
            'due_date_user_set' => 'boolean',
            'completed_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<Recommendation, $this> */
    public function recommendation(): BelongsTo
    {
        return $this->belongsTo(Recommendation::class);
    }

    /** @return BelongsTo<ActionPlan, $this> */
    public function actionPlan(): BelongsTo
    {
        return $this->belongsTo(ActionPlan::class);
    }

    /** @return HasMany<TaskVerification, $this> */
    public function verifications(): HasMany
    {
        return $this->hasMany(TaskVerification::class);
    }
}
