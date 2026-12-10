<?php

namespace App\Models;

use App\Enums\OrganizationRole;
use App\Enums\Permission;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * is_super_admin and current_organization_id are intentionally NOT mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = ['name', 'email', 'password', 'locale'];

    /** @var list<string> */
    protected $hidden = ['password', 'remember_token'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'is_super_admin' => false,
        'locale' => 'he',
        'current_organization_id' => null,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
        ];
    }

    /** @return BelongsToMany<Organization, $this> */
    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class)
            ->using(Membership::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /** @return BelongsTo<Organization, $this> */
    public function currentOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'current_organization_id');
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin' && $this->is_super_admin;
    }

    public function roleIn(Organization|int $organization): ?OrganizationRole
    {
        $organizationId = $organization instanceof Organization ? $organization->getKey() : $organization;

        $role = Membership::query()
            ->where('organization_id', $organizationId)
            ->where('user_id', $this->getKey())
            ->value('role');

        if ($role instanceof OrganizationRole || $role === null) {
            return $role;
        }

        return OrganizationRole::tryFrom((string) $role);
    }

    public function belongsToOrganization(Organization|int $organization): bool
    {
        return $this->roleIn($organization) !== null;
    }

    public function hasPermissionIn(Organization|int $organization, Permission $permission): bool
    {
        return (bool) $this->roleIn($organization)?->can($permission);
    }

    public function switchOrganization(Organization $organization): bool
    {
        if (! $this->belongsToOrganization($organization)) {
            return false;
        }

        $this->forceFill(['current_organization_id' => $organization->getKey()])->save();
        $this->setRelation('currentOrganization', $organization);

        return true;
    }
}
