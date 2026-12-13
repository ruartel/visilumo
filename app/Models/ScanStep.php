<?php

namespace App\Models;

use App\Enums\ScanStepKey;
use App\Enums\ScanStepStatus;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScanStep extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'scan_id', 'step', 'position', 'status', 'attempts', 'summary', 'reason', 'error', 'started_at', 'finished_at',
        'is_optional', 'duration_ms',
    ];

    protected function casts(): array
    {
        return [
            'step' => ScanStepKey::class,
            'status' => ScanStepStatus::class,
            'position' => 'integer',
            'attempts' => 'integer',
            'summary' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Scan, $this> */
    public function scan(): BelongsTo
    {
        return $this->belongsTo(Scan::class);
    }
}
