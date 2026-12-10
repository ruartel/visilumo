<?php

namespace App\Enums;

enum Permission: string
{
    case ViewBusinesses = 'businesses.view';
    case ManageBusinesses = 'businesses.manage';
    case RunScans = 'scans.run';
    case ManageMembers = 'members.manage';
    case ManageOrganization = 'organization.manage';
    case ViewBilling = 'billing.view';
    case ManageBilling = 'billing.manage';
    case DeleteOrganization = 'organization.delete';
}
