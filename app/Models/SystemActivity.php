<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemActivity extends Model
{
    protected $hidden = ['user_id'];

    protected $fillable = [
        'user_id', 'type', 'actor', 'actor_role', 'title', 'desc', 'icon', 'color',
        'subject_type', 'subject_id', 'is_deleted_subject',
    ];

    protected $casts = [
        'is_deleted_subject' => 'boolean',
    ];
}
