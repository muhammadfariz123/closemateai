<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CrewFeeTariff extends Model
{
    use HasFactory, HasPublicUuid;

    protected $hidden = ['user_id'];

    protected $fillable = [
        'user_id',
        'business_unit',
        'crew_name',
        'role',
        'standard_fee',
        'notes',
    ];

    protected $casts = [
        'standard_fee' => 'float',
    ];
}
