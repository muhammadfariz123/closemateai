<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StudioAddon extends Model
{
    use HasFactory;

    protected $table = 'studio_addons';

    protected $fillable = [
        'user_id',
        'name',
        'category',
        'price',
        'hpp_amount',
        'description',
    ];

    protected $casts = [
        'price' => 'float',
        'hpp_amount' => 'float',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
