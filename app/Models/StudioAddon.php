<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StudioAddon extends Model
{
    use HasFactory, HasPublicUuid;

    protected $table = 'studio_addons';

    protected $hidden = ['user_id'];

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
