<?php

namespace App\Models;

use App\Enums\FindingEffort;
use App\Enums\FindingSeverity;
use App\Enums\FindingStatus;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Rule-based finding. Title and description are translated from the rule key (findings.rules.*). */
class ScanFinding extends Model
{
    use BelongsToOrganization;

    /** Official Google Business Profile help pages (checked 2026-12-27). */
    public const GOOGLE_ADD_LISTING_URL = 'https://support.google.com/business/answer/2911778';

    public const GOOGLE_EDIT_LISTING_URL = 'https://support.google.com/business/answer/3039617';

    /** Evidence metric => translation key of the field name, for "what is missing". */
    private const FIELD_LABELS = [
        'profile.business.description' => 'businesses.fields.description',
        'profile.business.services' => 'onboarding.fields.services',
        'listing.phone' => 'businesses.fields.phone',
        'listing.website' => 'businesses.fields.website_url',
        'listing.address' => 'businesses.fields.address_line',
        'listing.category' => 'businesses.fields.category',
        'listing.opening_hours' => 'findings.opening_hours',
    ];

    protected $fillable = ['scan_id', 'business_id', 'rule', 'category', 'severity', 'effort', 'status', 'params', 'evidence'];

    protected function casts(): array
    {
        return [
            'severity' => FindingSeverity::class,
            'effort' => FindingEffort::class,
            'status' => FindingStatus::class,
            'params' => 'array',
            'evidence' => 'array',
        ];
    }

    /** @return BelongsTo<Scan, $this> */
    public function scan(): BelongsTo
    {
        return $this->belongsTo(Scan::class);
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function title(): string
    {
        return __('findings.rules.'.$this->rule.'.title', $this->safeParams());
    }

    public function description(): string
    {
        return __('findings.rules.'.$this->rule.'.description', $this->safeParams());
    }

    public function action(): string
    {
        return __('findings.rules.'.$this->rule.'.action', $this->safeParams());
    }

    /** @return list<string> Step-by-step fix, or [] when the rule has none. */
    public function steps(): array
    {
        $key = 'findings.rules.'.$this->rule.'.steps';
        $steps = __($key);

        return is_array($steps) ? array_values($steps) : [];
    }

    /** @return list<string> Names of the fields that were empty in this scan. */
    public function missingFields(): array
    {
        $missing = match ($this->rule) {
            'business_profile_incomplete' => fn (array $e) => $e['value'] === false,
            'listing_incomplete' => fn (array $e) => $e['availability'] === 'missing',
            default => fn (array $e) => false,
        };

        return collect($this->evidence)->filter($missing)
            ->map(fn (array $e) => self::FIELD_LABELS[$e['metric']] ?? null)->filter()
            ->map(fn (string $key) => __($key))->values()->all();
    }

    /** @return array{label: string, url: string}|null Google help page when the fix is made on Google. */
    public function googleLink(): ?array
    {
        return match ($this->rule) {
            'no_listing_linked', 'listing_not_found' => ['label' => __('findings.google_add'), 'url' => self::GOOGLE_ADD_LISTING_URL],
            'listing_incomplete', 'inconsistent_phone', 'inconsistent_website', 'inconsistent_name' => ['label' => __('findings.google_edit'), 'url' => self::GOOGLE_EDIT_LISTING_URL],
            default => null,
        };
    }

    /** The Visilumo screen where the user can fix this finding, or null when the fix is made elsewhere. */
    public function fixUrl(): ?string
    {
        return match ($this->rule) {
            'no_listing_linked', 'listing_not_found' => route('businesses.onboarding.edit', [$this->business_id, 'step' => 2]),
            'business_profile_incomplete' => route('businesses.edit', $this->business_id).'#description',
            'no_website', 'inconsistent_website' => route('businesses.edit', $this->business_id).'#website_url',
            'inconsistent_phone' => route('businesses.edit', $this->business_id).'#phone',
            'inconsistent_name' => route('businesses.edit', $this->business_id).'#name',
            default => null,
        };
    }

    /** The screen with the measurements behind this finding, or null when there is none. */
    public function detailsUrl(): ?string
    {
        return match ($this->category) {
            'website', 'conversion', 'performance' => route('businesses.website', $this->business_id),
            'search' => route('businesses.search', $this->business_id),
            default => null,
        };
    }

    /** @return array<string, string> Scalar params only; rendered escaped by Blade. */
    private function safeParams(): array
    {
        return array_map(fn ($v) => is_scalar($v) ? (string) $v : '', array_filter($this->params ?? [], 'is_scalar'));
    }
}
