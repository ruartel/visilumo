<?php

namespace App\Http\Controllers\Organizations;

use App\Enums\OrganizationRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\AddMemberRequest;
use App\Http\Requests\Organizations\UpdateMemberRoleRequest;
use App\Models\Organization;
use App\Models\User;
use App\Modules\Tenancy\Exceptions\MembershipException;
use App\Modules\Tenancy\OrganizationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MemberController extends Controller
{
    public function __construct(private readonly OrganizationService $organizations) {}

    public function index(Request $request, Organization $organization): View
    {
        $this->authorize('view', $organization);

        return view('organizations.members', [
            'organization' => $organization,
            'members' => $organization->members()->orderBy('name')->get(),
            'canManage' => $request->user()->can('manageMembers', $organization),
            'roles' => OrganizationRole::assignable(),
        ]);
    }

    /**
     * Phase 1: adds an existing registered user. Email invitations for new users are Phase 2.
     */
    public function store(AddMemberRequest $request, Organization $organization): RedirectResponse
    {
        $user = User::query()->where('email', $request->validated('email'))->first();

        if (! $user) {
            // Same message whether or not the email exists elsewhere would be ideal for privacy;
            // this is acceptable for an organization admin adding colleagues and is documented.
            return back()->withErrors(['email' => __('organizations.errors.user_not_found')])->withInput();
        }

        try {
            $this->organizations->addMember($organization, $user, OrganizationRole::from($request->validated('role')), $request->user());
        } catch (MembershipException $e) {
            return back()->withErrors(['email' => $e->getMessage()])->withInput();
        }

        return back()->with('status', __('organizations.member_added'));
    }

    public function update(UpdateMemberRoleRequest $request, Organization $organization, User $member): RedirectResponse
    {
        try {
            $this->organizations->changeRole($organization, $member, OrganizationRole::from($request->validated('role')), $request->user());
        } catch (MembershipException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', __('common.saved'));
    }

    public function destroy(Request $request, Organization $organization, User $member): RedirectResponse
    {
        $this->authorize('manageMembers', $organization);

        try {
            $this->organizations->removeMember($organization, $member, $request->user());
        } catch (MembershipException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', __('organizations.member_removed'));
    }
}
