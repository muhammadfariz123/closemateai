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
        'event_date' => 'date',
        'valid_until' => 'date',
        'approved_at' => 'datetime',
    ];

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
