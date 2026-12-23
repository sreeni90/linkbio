<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Profile;
use App\Models\User;

/**
 * Members prepare drafts and read statistics. Managers decide what visitors
 * see: publish, unpublish and delete. Each check reloads the membership.
 */
class ProfilePolicy
{
    private function atLeast(User $user, Profile $profile, Role $role): bool
    {
        return $profile->workspace->roleOf($user)?->atLeast($role) ?? false;
    }

    public function view(User $user, Profile $profile): bool
    {
        return $this->atLeast($user, $profile, Role::Member);
    }

    public function update(User $user, Profile $profile): bool
    {
        return $this->atLeast($user, $profile, Role::Member);
    }

    public function viewStats(User $user, Profile $profile): bool
    {
        return $this->atLeast($user, $profile, Role::Member);
    }

    public function publish(User $user, Profile $profile): bool
    {
        return $this->atLeast($user, $profile, Role::Manager);
    }

    public function unpublish(User $user, Profile $profile): bool
    {
        return $this->atLeast($user, $profile, Role::Manager);
    }

    public function delete(User $user, Profile $profile): bool
    {
        return $this->atLeast($user, $profile, Role::Manager);
    }

    /** Custom domains change where visitors find the page, so they are a manager's decision. */
    public function manageDomain(User $user, Profile $profile): bool
    {
        return $this->atLeast($user, $profile, Role::Manager);
    }
}
