<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Quotation extends Model
{
    protected $guarded = [];
    protected $hidden = ['user_id'];
    public $incrementing = false;
    protected $keyType = 'string';

    protected $casts = [
        'items' => 'array',
        'termins' => 'array',
        'event_date' => 'date:Y-m-d',
        'valid_until' => 'date:Y-m-d',
        'approved_at' => 'datetime',
    ];

    protected static function normalizeDateOnly($value): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return \Carbon\Carbon::instance($value)->timezone('Asia/Jakarta')->format('Y-m-d');
        }
        $str = trim((string) $value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $str)) {
            return $str;
        }
        try {
            return \Carbon\Carbon::parse($str)->timezone('Asia/Jakarta')->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function setEventDateAttribute($value): void
    {
        $this->attributes['event_date'] = self::normalizeDateOnly($value);
    }

    public function setValidUntilAttribute($value): void
    {
        $this->attributes['valid_until'] = self::normalizeDateOnly($value);
    }

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = (string) \Illuminate\Support\Str::uuid();
            }
            if (empty($model->public_token)) {
                $model->public_token = \Illuminate\Support\Str::random(32);
            }
        });
    }
}
