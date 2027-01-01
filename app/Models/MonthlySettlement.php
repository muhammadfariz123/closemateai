<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MonthlySettlement extends Model
{
    use HasFactory, HasPublicUuid;

    protected $hidden = ['user_id'];

    protected $fillable = [
        'user_id',
        'business_unit',
        'period_month',
        'saldo_awal',
        'saldo_cetak_frame',
        'kasbon_owner',
        'koreksi_cetak',
        'koreksi_frame',
        'album_magnetik_setoran',
        'profit_share_rules',
        'notes',
    ];

    protected $casts = [
        'saldo_awal' => 'float',
        'saldo_cetak_frame' => 'float',
        'kasbon_owner' => 'float',
        'koreksi_cetak' => 'float',
        'koreksi_frame' => 'float',
        'album_magnetik_setoran' => 'float',
        'profit_share_rules' => 'array',
    ];
}
