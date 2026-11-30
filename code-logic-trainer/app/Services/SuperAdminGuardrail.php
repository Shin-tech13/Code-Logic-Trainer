<?php

namespace App\Services;

use App\Exceptions\FinalSuperAdminException;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SuperAdminGuardrail
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(User $user, array $attributes): User
    {
        return DB::transaction(function () use ($user, $attributes): User {
            $activeSuperAdmins = User::query()
                ->where('role', User::ROLE_SUPER_ADMIN)
                ->where('account_status', 'approved')
                ->lockForUpdate()
                ->get(['id']);

            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->getKey());
            $willRemainActive = ($attributes['role'] ?? $lockedUser->role) === User::ROLE_SUPER_ADMIN
                && ($attributes['account_status'] ?? $lockedUser->account_status) === 'approved';

            if ($lockedUser->isSuperAdmin()
                && $lockedUser->account_status === 'approved'
                && ! $willRemainActive
                && $activeSuperAdmins->count() <= 1) {
                throw new FinalSuperAdminException;
            }

            $lockedUser->forceFill($attributes)->save();

            return $lockedUser;
        });
    }

    public function delete(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $activeSuperAdmins = User::query()
                ->where('role', User::ROLE_SUPER_ADMIN)
                ->where('account_status', 'approved')
                ->lockForUpdate()
                ->get(['id']);

            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->getKey());

            if ($lockedUser->isSuperAdmin()
                && $lockedUser->account_status === 'approved'
                && $activeSuperAdmins->count() <= 1) {
                throw new FinalSuperAdminException;
            }

            $lockedUser->delete();
        });
    }
}
