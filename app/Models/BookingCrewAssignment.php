<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BookingCrewAssignment extends Model
{
    use HasFactory, HasPublicUuid;

    protected $hidden = ['user_id'];

    protected $fillable = [
        'user_id',
        'booking_id',
        'business_unit',
        'crew_name',
        'role',
        'standard_fee',
        'custom_fee',
        'effective_fee',
    ];

    protected $casts = [
        'standard_fee' => 'float',
        'custom_fee' => 'float',
        'effective_fee' => 'float',
    ];

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }
}
