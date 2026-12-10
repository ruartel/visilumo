<?php

namespace App\Models;

use App\Enums\Feature;
use App\Enums\PlanBillingType;
use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    public const FREE = 'free';

    public const REPORT = 'report';

    public const PRO = 'pro';

    public const BUSINESS = 'business';

    public const AGENCY = 'agency';

    protected $fillable = [
        'code', 'name', 'description', 'billing_type', 'currency',
        'price_one_time_minor', 'price_monthly_minor', 'price_annual_minor',
        'trial_days', 'is_active', 'is_public', 'is_default', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'description' => 'array',
            'billing_type' => PlanBillingType::class,
            'price_one_time_minor' => 'integer',
            'price_monthly_minor' => 'integer',
            'price_annual_minor' => 'integer',
            'is_active' => 'boolean',
            'is_public' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    /** @return HasMany<PlanFeatureLimit, $this> */
    public function featureLimits(): HasMany
    {
        return $this->hasMany(PlanFeatureLimit::class);
    }

    public function localizedName(?string $locale = null): string
    {
        return $this->translated($this->name, $locale) ?? $this->code;
    }

    public function localizedDescription(?string $locale = null): ?string
    {
        return $this->translated($this->description, $locale);
    }

    /**
     * Limit configured on the plan. NULL means unlimited; a missing row means disabled (0).
     */
    public function limitFor(Feature $feature): ?int
    {
        $row = $this->featureLimits->firstWhere('feature', $feature->value);

        return $row ? $row->limit_value : 0;
    }

    /** @param array<string, string>|null $values */
    private function translated(?array $values, ?string $locale): ?string
    {
        if (! $values) {
            return null;
        }
        $locale ??= app()->getLocale();

        return $values[$locale] ?? $values[config('app.fallback_locale')] ?? reset($values) ?: null;
    }
}
