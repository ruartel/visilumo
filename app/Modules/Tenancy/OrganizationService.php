<?php

namespace App\Modules\Tenancy;

use App\Enums\BillingInterval;
use App\Enums\Feature;
use App\Enums\OrganizationRole;
use App\Enums\SubscriptionStatus;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Billing\EntitlementService;
use App\Modules\Tenancy\Exceptions\MembershipException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrganizationService
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly AuditLogger $audit,
    ) {}

    public function create(User $owner, string $name, ?string $locale = null): Organization
    {
        return DB::transaction(function () use ($owner, $name, $locale) {
            $organization = new Organization([
                'name' => $name,
                'slug' => $this->uniqueSlug($name),
                'locale' => $locale ?? $owner->locale ?? config('app.locale'),
                'billing_email' => $owner->email,
            ]);
            $organization->owner_id = $owner->getKey();
            $organization->save();

            $organization->members()->attach($owner->getKey(), ['role' => OrganizationRole::Owner->value]);

            $defaultPlan = Plan::query()->where('is_default', true)->first()
                ?? Plan::query()->where('code', Plan::FREE)->first();

            if ($defaultPlan) {
                $organization->subscriptions()->create([
                    'plan_id' => $defaultPlan->getKey(),
                    'status' => SubscriptionStatus::Active,
                    'billing_interval' => BillingInterval::None,
                    'price_minor' => 0,
                    'currency' => $defaultPlan->currency,
                    'current_period_starts_at' => now(),
                ]);
            }

            if (! $owner->current_organization_id) {
                $owner->switchOrganization($organization);
            }

            $this->audit->log('organization.created', $organization, organizationId: $organization->getKey(), userId: $owner->getKey());

            return $organization;
        });
    }

    /** @throws MembershipException */
    public function addMember(Organization $organization, User $user, OrganizationRole $role, ?User $actor = null): void
    {
        if ($role === OrganizationRole::Owner) {
            throw new MembershipException(__('organizations.errors.owner_not_assignable'));
        }

        if ($user->belongsToOrganization($organization)) {
            throw new MembershipException(__('organizations.errors.already_member'));
        }

        $this->entitlements->ensureAllowsAnother(
            $organization,
            Feature::MaxTeamMembers,
            $organization->members()->count(),
        );

        $organization->members()->attach($user->getKey(), ['role' => $role->value]);

        if (! $user->current_organization_id) {
            $user->switchOrganization($organization);
        }

        $this->audit->log('member.added', $organization, ['user_id' => $user->getKey(), 'role' => $role->value], $organization->getKey(), $actor?->getKey());
    }

    /** @throws MembershipException */
    public function changeRole(Organization $organization, User $member, OrganizationRole $role, ?User $actor = null): void
    {
        $current = $member->roleIn($organization) ?? throw new MembershipException(__('organizations.errors.not_member'));

        if ($current === OrganizationRole::Owner || $role === OrganizationRole::Owner) {
            throw new MembershipException(__('organizations.errors.owner_not_assignable'));
        }

        Membership::query()
            ->where('organization_id', $organization->getKey())
            ->where('user_id', $member->getKey())
            ->update(['role' => $role->value, 'updated_at' => now()]);

        $this->audit->log('member.role_changed', $organization, [
            'user_id' => $member->getKey(), 'from' => $current->value, 'to' => $role->value,
        ], $organization->getKey(), $actor?->getKey());
    }

    /** @throws MembershipException */
    public function removeMember(Organization $organization, User $member, ?User $actor = null): void
    {
        $role = $member->roleIn($organization) ?? throw new MembershipException(__('organizations.errors.not_member'));

        if ($role === OrganizationRole::Owner && $organization->ownersCount() <= 1) {
            throw new MembershipException(__('organizations.errors.last_owner'));
        }

        $organization->members()->detach($member->getKey());

        if ((int) $member->current_organization_id === $organization->getKey()) {
            $next = $member->organizations()->first();
            $member->forceFill(['current_organization_id' => $next?->getKey()])->save();
        }

        $this->audit->log('member.removed', $organization, ['user_id' => $member->getKey()], $organization->getKey(), $actor?->getKey());
    }

    /**
     * Deletes the organization and all tenant data (businesses, scans, usage...).
     * Hard delete: tenant rows cascade at the database level. Audit rows are kept
     * with organization_id set to NULL.
     */
    public function delete(Organization $organization, ?User $actor = null): void
    {
        DB::transaction(function () use ($organization, $actor) {
            $this->audit->log('organization.deleted', null, [
                'organization_id' => $organization->getKey(),
                'name' => $organization->name,
            ], null, $actor?->getKey());

            User::query()
                ->where('current_organization_id', $organization->getKey())
                ->update(['current_organization_id' => null]);

            $organization->forceDelete();
        });
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'org';
        $base = Str::limit($base, 40, '');

        do {
            $slug = $base.'-'.Str::lower(Str::random(6));
        } while (Organization::withTrashed()->where('slug', $slug)->exists());

        return $slug;
    }
}
