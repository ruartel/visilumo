<?php

namespace App\Models;

use App\Enums\DataProvenance;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Native (Visilumo crawler) audit of a website: technical, on-page and conversion checks. */
class WebsiteAudit extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['business_id', 'scan_id', 'competitor_id', 'url', 'final_url', 'status', 'page_limit', 'pages_crawled', 'robots_status', 'sitemap_status', 'https', 'ssl_valid', 'http_redirects_to_https', 'technical_score', 'onpage_score', 'conversion_score', 'checks_passed', 'checks_total', 'summary', 'provenance', 'error', 'started_at', 'finished_at'];

    protected function casts(): array
    {
        return [
            'provenance' => DataProvenance::class,
            'https' => 'boolean',
            'ssl_valid' => 'boolean',
            'http_redirects_to_https' => 'boolean',
            'technical_score' => 'integer',
            'onpage_score' => 'integer',
            'conversion_score' => 'integer',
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

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<Competitor, $this> */
    public function competitor(): BelongsTo
    {
        return $this->belongsTo(Competitor::class);
    }

    /** @return HasMany<WebsiteAuditPage, $this> */
    public function pages(): HasMany
    {
        return $this->hasMany(WebsiteAuditPage::class);
    }

    /** @return HasMany<WebsiteAuditFinding, $this> */
    public function checks(): HasMany
    {
        return $this->hasMany(WebsiteAuditFinding::class);
    }

    /** Average of the available section scores, NULL when none is available. */
    public function overallScore(): ?int
    {
        $scores = array_filter([$this->technical_score, $this->onpage_score, $this->conversion_score], fn ($s) => $s !== null);

        return $scores === [] ? null : (int) round(array_sum($scores) / count($scores));
    }
}
