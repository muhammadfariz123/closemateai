<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class HrisAnnouncement extends Model
{
    use HasFactory, HasPublicUuid;

    protected $table = 'hris_announcements';

    protected $hidden = ['user_id'];

    protected $fillable = [
        'user_id',
        'title',
        'content',
        'category',
        'is_pinned',
    ];

    protected $casts = [
        'is_pinned' => 'boolean',
    ];
}

