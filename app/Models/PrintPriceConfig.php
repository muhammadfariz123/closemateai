<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PrintPriceConfig extends Model
{
    use HasFactory, HasPublicUuid;

    protected $hidden = ['user_id'];

    protected $fillable = [
        'user_id',
        'business_unit',
        'period_month',
        'price_4r_sheet',
        'price_10r',
        'price_12r_cetak',
        'price_12r_frame',
        'price_16r_cetak',
        'price_16r_frame',
        'price_20r_cetak',
        'price_20r_frame',
        'price_wedding_book',
    ];

    protected $casts = [
        'price_4r_sheet' => 'float',
        'price_10r' => 'float',
        'price_12r_cetak' => 'float',
        'price_12r_frame' => 'float',
        'price_16r_cetak' => 'float',
        'price_16r_frame' => 'float',
        'price_20r_cetak' => 'float',
        'price_20r_frame' => 'float',
        'price_wedding_book' => 'float',
    ];
}
