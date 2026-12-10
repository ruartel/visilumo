<?php

namespace App\Models;

use App\Enums\BusinessStatus;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\BusinessFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Business extends Model
{
    /** @use HasFactory<BusinessFactory> */
    use BelongsToOrganization, HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'category', 'description', 'website_url', 'phone', 'email',
        'google_place_id', 'locale', 'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => BusinessStatus::class,
            'latest_score' => 'integer',
            'last_scanned_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<BusinessLocation, $this> */
    public function locations(): HasMany
    {
        return $this->hasMany(BusinessLocation::class);
    }

    /** @return HasOne<BusinessLocation, $this> */
    public function primaryLocation(): HasOne
    {
        return $this->hasOne(BusinessLocation::class)->where('is_primary', true);
    }

    /** @return HasMany<BusinessKeyword, $this> */
    public function keywords(): HasMany
    {
        return $this->hasMany(BusinessKeyword::class);
    }

    /** @return HasMany<Competitor, $this> */
    public function competitors(): HasMany
    {
        return $this->hasMany(Competitor::class);
    }

    /** @return HasMany<Scan, $this> */
    public function scans(): HasMany
    {
        return $this->hasMany(Scan::class);
    }
}
