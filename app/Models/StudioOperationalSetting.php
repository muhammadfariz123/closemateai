<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StudioOperationalSetting extends Model
{
    use HasFactory;

    protected $hidden = ['user_id'];

    protected $table = 'studio_operational_settings';

    protected $fillable = [
        'user_id',
        'daily_quota_sessions',
        'open_hour',
        'close_hour',
        'slot_duration_hours',
        'notes',
        'hpp_templates',
    ];

    protected $casts = [
        'daily_quota_sessions' => 'integer',
        'slot_duration_hours' => 'float',
        'hpp_templates' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
