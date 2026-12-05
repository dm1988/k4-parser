<?php

namespace App\Policies;

use App\Models\PayAuditRun;
use App\Models\User;

class PayAuditRunPolicy
{
    public function view(User $user, PayAuditRun $payAuditRun): bool
    {
        return $payAuditRun->user_id === $user->id && $user->canUsePayAudit();
    }
}
