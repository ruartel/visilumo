<?php

namespace App\Models;

use App\Enums\KeywordIntent;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessKeyword extends Model
{
    use BelongsToOrganization, HasFactory;

    protected $fillable = [
        'business_id', 'business_location_id', 'keyword', 'locale', 'is_active', 'intent', 'location', 'device', 'priority',
        'source', 'last_scanned_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'intent' => KeywordIntent::class,
            'priority' => 'integer',
            'last_scanned_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<BusinessLocation, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(BusinessLocation::class, 'business_location_id');
    }
}
