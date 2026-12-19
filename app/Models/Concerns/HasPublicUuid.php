<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

trait HasPublicUuid
{
    protected static array $hasUuidColumnCache = [];

    protected static function tableHasUuidColumn(string $table): bool
    {
        if (!empty(self::$hasUuidColumnCache[$table])) {
            return true;
        }
        try {
            if (Schema::hasColumn($table, 'uuid')) {
                self::$hasUuidColumnCache[$table] = true;
                return true;
            }
        } catch (\Throwable $e) {
            return false;
        }
        return false;
    }

    protected static function bootHasPublicUuid(): void
    {
        static::creating(function ($model) {
            if (empty($model->uuid) && static::tableHasUuidColumn($model->getTable())) {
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
            $table = (new static())->getTable();
            if (!static::tableHasUuidColumn($table)) {
                return null;
            }
            return $query->where('uuid', $raw)->first();
        }

        if (is_numeric($raw)) {
            return $query->where('id', (int) $raw)->first();
        }

        return null;
    }
}
