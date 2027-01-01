<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StudioPackage extends Model
{
    use HasFactory, HasPublicUuid;

    protected $table = 'studio_packages';

    protected $hidden = ['user_id'];

    protected $fillable = [
        'user_id',
        'business_unit',
        'name',
        'category',
        'price',
        'cost_cetak',
        'cost_bingkai',
        'cost_album',
        'cost_kru',
        'cost_lainnya',
        'print_composition',
        'hpp_total',
        'description',
        'status',
    ];

    protected $casts = [
        'price' => 'float',
        'cost_cetak' => 'float',
        'cost_bingkai' => 'float',
        'cost_album' => 'float',
        'cost_kru' => 'float',
        'cost_lainnya' => 'float',
        'print_composition' => 'array',
        'hpp_total' => 'float',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
