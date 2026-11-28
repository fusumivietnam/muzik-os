<?php

namespace App\Policies;

use App\Models\User;

class CatalogPolicy
{
    public function viewInternal(User $user): bool
    {
        return $user->hasVerifiedEmail() && in_array($user->catalog_role, ['editor', 'reviewer', 'publisher', 'owner'], true);
    }

    public function edit(User $user): bool
    {
        return $user->hasVerifiedEmail() && in_array($user->catalog_role, ['editor', 'owner'], true);
    }

    public function review(User $user): bool
    {
        return $user->hasVerifiedEmail() && in_array($user->catalog_role, ['reviewer', 'owner'], true);
    }

    public function publish(User $user): bool
    {
        return $user->hasVerifiedEmail() && in_array($user->catalog_role, ['publisher', 'owner'], true);
    }

    public function recordRights(User $user): bool
    {
        return $user->hasVerifiedEmail() && $user->catalog_role === 'owner';
    }
}
