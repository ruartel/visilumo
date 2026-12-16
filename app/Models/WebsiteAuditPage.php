<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A crawled page. Content is untrusted: always escape when rendering. */
class WebsiteAuditPage extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['website_audit_id', 'url', 'final_url', 'depth', 'http_status', 'content_type', 'response_ms', 'bytes', 'title', 'meta_description', 'h1_count', 'canonical_url', 'is_indexable', 'lang', 'has_viewport', 'images', 'images_missing_alt', 'internal_links', 'data', 'error', 'fetched_at'];

    protected function casts(): array
    {
        return [
            'is_indexable' => 'boolean',
            'has_viewport' => 'boolean',
            'data' => 'array',
            'fetched_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<WebsiteAudit, $this> */
    public function audit(): BelongsTo
    {
        return $this->belongsTo(WebsiteAudit::class, 'website_audit_id');
    }
}
