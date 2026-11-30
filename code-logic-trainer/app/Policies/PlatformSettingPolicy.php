<?php

namespace App\Policies;

use App\Models\User;

class PlatformSettingPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isSuperAdmin();
    }

    public function update(User $actor): bool
    {
        return $actor->isSuperAdmin();
    }
}
