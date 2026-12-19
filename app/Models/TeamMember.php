<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TeamMember extends Model
{
    use HasFactory, HasPublicUuid;

    protected $guarded = [];
    protected $hidden = ['user_id'];

    protected $casts = [
        'invited_at' => 'datetime',
        'joined_at' => 'datetime',
        'reset_sent_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
