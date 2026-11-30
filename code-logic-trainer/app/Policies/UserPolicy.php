<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isStaffAdmin() || $actor->isProfessor();
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->canManageUser($target)
            || ($actor->isProfessor() && $target->isStudent());
    }

    public function updateRole(User $actor, User $target, string $role): bool
    {
        if ($actor->is($target)) {
            return false;
        }

        if ($actor->isSuperAdmin()) {
            return ! $target->isSuperAdmin()
                && in_array($role, User::GOVERNANCE_ASSIGNABLE_ROLES, true);
        }

        return $actor->isAdmin()
            && ! $target->isSuperAdmin()
            && in_array($role, User::ADMIN_ASSIGNABLE_ROLES, true);
    }

    public function updateStatus(User $actor, User $target): bool
    {
        return $actor->canManageUser($target);
    }

    public function delete(User $actor, User $target): bool
    {
        return $actor->canManageUser($target);
    }
}
