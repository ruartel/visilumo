<?php

namespace App\Models;

use App\Enums\DataProvenance;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One keyword checked in one scan. position NULL = not found within checked_depth results. */
class ScanKeywordResult extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'scan_id', 'business_keyword_id', 'keyword', 'locale', 'position', 'checked_depth', 'result_url',
        'top_domains', 'provider', 'provenance', 'checked_at',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'checked_depth' => 'integer',
            'top_domains' => 'array',
            'provenance' => DataProvenance::class,
            'checked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Scan, $this> */
    public function scan(): BelongsTo
    {
        return $this->belongsTo(Scan::class);
    }
}
