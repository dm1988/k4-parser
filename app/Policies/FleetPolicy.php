<?php

namespace App\Policies;

use App\Models\Fleet;
use App\Models\User;
use App\Policies\Concerns\ChecksAdmin;

class FleetPolicy
{
    use ChecksAdmin;

    public function viewAny(User $user): bool
    {
        return $this->admin($user);
    }

    public function view(User $user, Fleet $fleet): bool
    {
        return $this->admin($user);
    }

    public function create(User $user): bool
    {
        return $this->admin($user);
    }

    public function update(User $user, Fleet $fleet): bool
    {
        return $this->admin($user);
    }

    /**
     * A fleet can be deleted only while no aircraft or pilot uses it; otherwise deactivate it.
     */
    public function delete(User $user, Fleet $fleet): bool
    {
        return $this->admin($user) && ! $fleet->aircraft()->exists() && ! $fleet->pilots()->exists();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Fleet $fleet): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Fleet $fleet): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}
