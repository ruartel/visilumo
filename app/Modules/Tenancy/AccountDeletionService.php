<?php

namespace App\Modules\Tenancy;

use App\Enums\OrganizationRole;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a user account. Organizations where the user is the only owner are deleted
 * with all their business data; in shared organizations only the membership is removed.
 */
class AccountDeletionService
{
    public function __construct(
        private readonly OrganizationService $organizations,
        private readonly AuditLogger $audit,
    ) {}

    public function delete(User $user): void
    {
        DB::transaction(function () use ($user) {
            foreach ($user->organizations()->get() as $organization) {
                $isOwner = $organization->pivot->role === OrganizationRole::Owner;

                if ($isOwner && $organization->ownersCount() <= 1) {
                    $this->organizations->delete($organization, $user);
                }
            }

            $this->audit->log('user.deleted', null, ['user_id' => $user->getKey()], userId: null);

            $user->delete();
        });
    }
}
