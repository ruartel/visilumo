<?php

namespace App\Models;

use App\Enums\DataAvailability;
use App\Enums\DataProvenance;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Normalized evidence: one metric of one subject in one scan, with availability and provenance. */
class ScanResult extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['scan_id', 'business_id', 'competitor_id', 'subject', 'category', 'metric', 'value', 'availability', 'provenance', 'confidence', 'provider', 'source_url', 'evidence_ref', 'collected_at', 'expires_at'];

    protected function casts(): array
    {
        return [
            'value' => 'json',
            'availability' => DataAvailability::class,
            'provenance' => DataProvenance::class,
            'confidence' => 'integer',
            'collected_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Scan, $this> */
    public function scan(): BelongsTo
    {
        return $this->belongsTo(Scan::class);
    }
}
