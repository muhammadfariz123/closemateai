<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

trait HasPublicUuid
{
    protected static function bootHasPublicUuid(): void
    {
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    /**
     * SEC-04: Lookup strictly within owner tenant scope by UUID (preferred) or legacy sequential ID.
     */
    public static function findForOwner(int $ownerId, int|string|null $idOrUuid): ?static
    {
        if ($idOrUuid === null || $idOrUuid === '') {
            return null;
        }

        $query = static::where('user_id', $ownerId);
        $raw = (string) $idOrUuid;

        if (Str::isUuid($raw)) {
            return $query->where('uuid', $raw)->first();
        }

        if (is_numeric($raw)) {
            return $query->where('id', (int) $raw)->first();
        }

        return null;
    }
}
