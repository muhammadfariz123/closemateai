<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $hidden = ['user_id'];

    protected $fillable = [
        'user_id',
        'booking_id',
        'invoice_id',
        'amount',
        'payment_date',
        'method',
        'note',
        'proof_url',
        'recorded_by',
    ];

    protected $casts = [
        'amount' => 'float',
        'payment_date' => 'date:Y-m-d',
    ];

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class, 'invoice_id');
    }
}
