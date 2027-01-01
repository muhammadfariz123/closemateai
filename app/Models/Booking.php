<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    use HasPublicUuid;

    protected $guarded = [];
    protected $hidden = ['user_id'];
    
    protected $casts = [
        'addons' => 'array',
        'operational_costs' => 'array',
        'team_members' => 'array',
        'event_date' => 'date:Y-m-d',
        'payment_date' => 'date:Y-m-d',
        'production_tracks' => 'array',
        'package_price' => 'float',
        'package_qty' => 'integer',
        'paid_amount' => 'float',
        'discount' => 'float',
        'extras_amount' => 'float',
        'total_income' => 'float',
        'total_operational_cost' => 'float',
        'net_profit' => 'float',
        // WA Booking Form Fields
        'dp_amount' => 'float',
        'dp_required' => 'float',
        'transport_cost' => 'float',
        'total_dp' => 'float',
        'is_sample' => 'boolean',
        'wa_form_filled_at' => 'datetime',
        'dp_proof_uploaded_at' => 'datetime',
        'verified_at' => 'datetime',
        // Financial Breakdown Fields
        'cost_crew_foto' => 'float',
        'cost_cetak_4r' => 'float',
        'cost_packaging' => 'float',
        'cost_album' => 'float',
        'cost_cetak_jumbo' => 'float',
        'cost_crew_cinema' => 'float',
        'laba_cinema' => 'float',
        'cost_crew_liputan' => 'float',
        'laba_liputan' => 'float',
        'cost_crew_konten' => 'float',
        'laba_konten' => 'float',
        'sales_fee' => 'float',
        'crew_fee_details' => 'array',
        'package_features' => 'array',
        'extras_detail' => 'array',
    ];

    protected function serializeDate(\DateTimeInterface $date): string
    {
        return $date->format('Y-m-d');
    }

    public function setEventDateAttribute($value)
    {
        $this->attributes['event_date'] = (empty($value) || (is_string($value) && trim($value) === '')) ? null : $value;
    }

    public function setPaymentDateAttribute($value)
    {
        $this->attributes['payment_date'] = (empty($value) || (is_string($value) && trim($value) === '')) ? null : $value;
    }

    public function setStartTimeAttribute($value)
    {
        $this->attributes['start_time'] = (empty($value) || (is_string($value) && trim($value) === '')) ? null : $value;
    }

    public function setEndTimeAttribute($value)
    {
        $this->attributes['end_time'] = (empty($value) || (is_string($value) && trim($value) === '')) ? null : $value;
    }

    public function setPaymentStatusAttribute($value)
    {
        $this->attributes['payment_status'] = (empty($value) || (is_string($value) && trim($value) === '')) ? 'Menunggu DP' : $value;
    }

    public function setProductionStatusAttribute($value)
    {
        $this->attributes['production_status'] = (empty($value) || (is_string($value) && trim($value) === '')) ? 'Pre-Event' : $value;
    }

    protected static function boot()
    {
        parent::boot();
        
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) \Illuminate\Support\Str::uuid();
            }
            if (empty($model->public_progress_token)) {
                $model->public_progress_token = \Illuminate\Support\Str::random(32);
            }
            if (empty($model->public_review_token)) {
                $model->public_review_token = \Illuminate\Support\Str::random(32);
            }
            if (empty($model->payment_status)) {
                $model->payment_status = 'DP 1';
            }
            if (empty($model->production_status)) {
                $model->production_status = 'Pre-Event';
            }
            if ($model->package_price === null) {
                $model->package_price = 0;
            }
            if ($model->paid_amount === null) {
                $model->paid_amount = 0;
            }
            if (empty($model->package_qty)) {
                $model->package_qty = 1;
            }
        });

        static::saving(function ($model) {
            if (empty($model->payment_status)) {
                $model->payment_status = 'DP 1';
            }
            if (empty($model->production_status)) {
                $model->production_status = 'Pre-Event';
            }
            if (empty($model->client_name)) {
                $model->client_name = 'Klien Baru';
            }
            if (empty($model->client_wa_number)) {
                $model->client_wa_number = '-';
            }
            if ($model->package_price === null) {
                $model->package_price = 0;
            }
            if ($model->paid_amount === null) {
                $model->paid_amount = 0;
            }
            if (empty($model->package_qty)) {
                $model->package_qty = 1;
            }
        });
    }

    public function crewAssignments()
    {
        return $this->hasMany(BookingCrewAssignment::class, 'booking_id');
    }
}
