<?php

namespace App\Models;

use App\Enums\AuditCheckStatus;
use App\Enums\FindingSeverity;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Result of one website audit check. */
class WebsiteAuditFinding extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['website_audit_id', 'check_key', 'category', 'status', 'severity', 'details'];

    protected function casts(): array
    {
        return [
            'status' => AuditCheckStatus::class,
            'severity' => FindingSeverity::class,
            'details' => 'array',
        ];
    }

    /** @return BelongsTo<WebsiteAudit, $this> */
    public function audit(): BelongsTo
    {
        return $this->belongsTo(WebsiteAudit::class, 'website_audit_id');
    }
}
