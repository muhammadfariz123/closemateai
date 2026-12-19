<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\User;

class BookingPolicy extends TenantOwnedPolicy
{
    public function view(User $user, object $model): bool
    {
        return parent::view($user, $model)
            && ($user->hasOwnerAccess() || $user->isAdminCs() || $user->isProduction());
    }

    public function update(User $user, object $model): bool
    {
        return parent::update($user, $model)
            && ($user->hasOwnerAccess() || $user->isAdminCs() || $user->isProduction());
    }

    public function delete(User $user, object $model): bool
    {
        return parent::delete($user, $model)
            && ($user->hasOwnerAccess() || $user->isAdminCs());
    }

    public function verifyDp(User $user, Booking $booking): bool
    {
        return $this->ownsModel($user, $booking) && $user->hasOwnerAccess();
    }
}
