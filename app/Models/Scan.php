<?php

namespace App\Models;

use App\Enums\ScanStatus;
use App\Enums\ScanType;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Scan extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'business_id', 'requested_by', 'type', 'status', 'dedup_key', 'active_lock',
        'input', 'result', 'score', 'error', 'attempts', 'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => ScanType::class,
            'status' => ScanStatus::class,
            'input' => 'array',
            'result' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
