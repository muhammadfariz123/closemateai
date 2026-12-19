<?php

namespace App\Policies;

use App\Models\User;

class TenantOwnedPolicy
{
    protected function ownsModel(User $user, object $model): bool
    {
        return (int) ($model->user_id ?? 0) === (int) $user->getEffectiveOwnerId();
    }

    public function viewAny(User $user): bool
    {
        return $user->isOwner() || !empty($user->owner_id);
    }

    public function view(User $user, object $model): bool
    {
        return $this->ownsModel($user, $model);
    }

    public function create(User $user): bool
    {
        return $user->isOwner() || !empty($user->owner_id);
    }

    public function update(User $user, object $model): bool
    {
        return $this->ownsModel($user, $model);
    }

    public function delete(User $user, object $model): bool
    {
        return $this->ownsModel($user, $model);
    }
}
