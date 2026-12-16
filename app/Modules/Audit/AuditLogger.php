<?php

namespace App\Modules\Audit;

use App\Models\AuditLog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AuditLogger
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly ?Request $request = null,
    ) {}

    /**
     * @param  array<string, mixed>  $metadata  Never pass secrets, tokens or payment data.
     */
    public function log(
        string $action,
        ?Model $subject = null,
        array $metadata = [],
        ?int $organizationId = null,
        ?int $userId = null,
    ): AuditLog {
        $request = $this->request ?? request();

        return AuditLog::create([
            'organization_id' => $organizationId ?? $this->subjectOrganizationId($subject) ?? $this->tenant->id(),
            'user_id' => $userId ?? auth()->id(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'metadata' => $metadata ?: null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 512) : null,
        ]);
    }

    /** Subjects without an organization (global AI prompts, models) are logged without one. */
    private function subjectOrganizationId(?Model $subject): ?int
    {
        if ($subject === null || ! array_key_exists('organization_id', $subject->getAttributes())) {
            return null;
        }

        return $subject->getAttribute('organization_id');
    }
}
