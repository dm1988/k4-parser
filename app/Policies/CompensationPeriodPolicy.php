<?php

namespace App\Policies;

use App\Models\CompensationPeriod;
use App\Models\User;
use App\Policies\Concerns\ChecksAdmin;

class CompensationPeriodPolicy
{
    use ChecksAdmin;

    public function viewAny(User $user): bool
    {
        return $this->admin($user);
    }

    public function view(User $user, CompensationPeriod $compensationPeriod): bool
    {
        return $this->admin($user);
    }

    public function create(User $user): bool
    {
        return $this->admin($user);
    }

    public function update(User $user, CompensationPeriod $compensationPeriod): bool
    {
        return $this->admin($user);
    }

    public function delete(User $user, CompensationPeriod $compensationPeriod): bool
    {
        return $this->admin($user) && ! $compensationPeriod->revisions()->exists();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, CompensationPeriod $compensationPeriod): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, CompensationPeriod $compensationPeriod): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}
