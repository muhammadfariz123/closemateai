<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;

class Chat extends Model
{
    use HasPublicUuid;

    protected $guarded = [];
    protected $hidden = ['user_id'];
    
    public function messages()
    {
        return $this->hasMany(Message::class);
    }
    
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
