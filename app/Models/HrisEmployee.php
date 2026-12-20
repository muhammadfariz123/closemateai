<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class HrisEmployee extends Model
{
    use HasFactory, HasPublicUuid;

    protected $table = 'hris_employees';

    protected $hidden = ['user_id'];

    protected $fillable = [
        'user_id',
        'auth_user_id',
        'employee_code',
        'name',
        'email',
        'nik',
        'phone',
        'gender',
        'birth_date',
        'address',
        'division',
        'position',
        'shift',
        'role',
        'base_salary',
        'meal_rate',
        'overtime_rate',
        'bonus_rate',
        'bank_name',
        'bank_account',
        'allowance',
        'leave_balance',
        'status',
        'avatar_url',
        'is_sample',
    ];

    protected $casts = [
        'base_salary' => 'float',
        'allowance' => 'float',
        'leave_balance' => 'integer',
        'is_sample' => 'boolean',
    ];

    public function attendances()
    {
        return $this->hasMany(HrisAttendance::class, 'employee_id');
    }

    public function leaves()
    {
        return $this->hasMany(HrisLeave::class, 'employee_id');
    }

    public function overtimes()
    {
        return $this->hasMany(HrisOvertime::class, 'employee_id');
    }

    public function payrolls()
    {
        return $this->hasMany(HrisPayroll::class, 'employee_id');
    }

    public function isMarketing(): bool
    {
        return strtolower($this->division ?? '') === 'marketing';
    }

    public function canManage(): bool
    {
        return in_array(strtolower($this->role ?? ''), ['owner', 'admin', 'hr', 'supervisor']);
    }
}

