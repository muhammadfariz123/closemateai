<?php

namespace App\Policies;

use App\Models\HrisEmployee;
use App\Models\HrisPayroll;
use App\Models\User;

class HrisPayrollPolicy extends TenantOwnedPolicy
{
    public function view(User $user, object $model): bool
    {
        if (!$this->ownsModel($user, $model)) {
            return false;
        }
        if ($user->hasOwnerAccess()) {
            return true;
        }
        if (!$model instanceof HrisPayroll) {
            return false;
        }

        $emp = HrisEmployee::where('user_id', $user->getEffectiveOwnerId())
            ->where(fn ($q) => $q->where('auth_user_id', $user->id)->orWhereRaw('LOWER(email) = ?', [strtolower($user->email)]))
            ->first();

        return $emp && (int) $model->employee_id === (int) $emp->id;
    }

    public function update(User $user, object $model): bool
    {
        return $this->ownsModel($user, $model) && $user->hasOwnerAccess();
    }

    public function delete(User $user, object $model): bool
    {
        return $this->ownsModel($user, $model) && $user->hasOwnerAccess();
    }
}
