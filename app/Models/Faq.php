<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;

class Faq extends Model
{
    use HasPublicUuid;

    protected $hidden = ['user_id'];

    protected $fillable = [
        'user_id',
        'question',
        'answer',
        'category',
        'sort_order',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
