<?php

namespace App\Policies;

use App\Models\PayCalendarDocument;
use App\Models\User;
use App\Policies\Concerns\ChecksAdmin;

class PayCalendarDocumentPolicy
{
    use ChecksAdmin;

    public function viewAny(User $user): bool
    {
        return $this->admin($user);
    }

    public function view(User $user, PayCalendarDocument $payCalendarDocument): bool
    {
        return $this->admin($user) || ($payCalendarDocument->isPublished() && $user->canUsePayAudit());
    }

    public function create(User $user): bool
    {
        return $this->admin($user);
    }

    public function update(User $user, PayCalendarDocument $payCalendarDocument): bool
    {
        return $this->admin($user);
    }

    public function delete(User $user, PayCalendarDocument $payCalendarDocument): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, PayCalendarDocument $payCalendarDocument): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, PayCalendarDocument $payCalendarDocument): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}
