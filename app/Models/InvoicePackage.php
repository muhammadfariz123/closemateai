<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InvoicePackage extends Model
{
    use HasFactory, HasPublicUuid;

    protected $table = 'invoice_packages';

    protected $hidden = ['user_id'];

    protected $fillable = [
        'user_id',
        'name',
        'price',
        'discount',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
