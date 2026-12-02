<?php

namespace App\Services\Auth;

use App\Models\AuthIdentity;
use App\Models\PendingRegistration;
use App\Models\User;

final class PasswordRecoveryPolicy
{
    public function isEligible(User $user): bool
    {
        if ($user->password_login_enabled === false) {
            return false;
        }

        if ($user->password_login_enabled === null) {
            $hasGoogleIdentity = AuthIdentity::query()
                ->where('user_id', $user->getKey())
                ->where('provider', AuthIdentity::PROVIDER_GOOGLE)
                ->exists();

            if ($hasGoogleIdentity) {
                return false;
            }
        }

        $pending = PendingRegistration::query()->where('user_id', $user->getKey())->first();

        return $pending === null || $pending->isProvisioned();
    }
}
