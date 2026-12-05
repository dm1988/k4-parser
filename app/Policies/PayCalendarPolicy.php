<?php

namespace App\Policies;

use App\Models\PayCalendar;
use App\Models\User;
use App\Policies\Concerns\ChecksAdmin;

class PayCalendarPolicy
{
    use ChecksAdmin;

    public function viewAny(User $user): bool
    {
        return $this->admin($user);
    }

    public function view(User $user, PayCalendar $payCalendar): bool
    {
        return $this->admin($user);
    }

    public function create(User $user): bool
    {
        return $this->admin($user);
    }

    public function update(User $user, PayCalendar $payCalendar): bool
    {
        return $this->admin($user);
    }

    public function delete(User $user, PayCalendar $payCalendar): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, PayCalendar $payCalendar): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, PayCalendar $payCalendar): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}
