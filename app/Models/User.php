<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const OWNER_EMAIL = 'penapict@gmail.com';
    public const DEFAULT_OWNER_PASSWORD = 'Penapict2026!';

    protected $attributes = [
        'two_factor_enabled' => true,
    ];

    protected static function booted(): void
    {
        static::deleting(function (User $user) {
            if (strtolower((string) $user->email) === self::OWNER_EMAIL && !app()->runningUnitTests()) {
                throw new \RuntimeException('DIBLOKIR (RT-05): Akun Owner ' . self::OWNER_EMAIL . ' dilindungi dan tidak dapat dihapus.');
            }
        });
    }

    public static function ensurePenapictOwner(): self
    {
        $owner = self::whereRaw('LOWER(email) = ?', [self::OWNER_EMAIL])->first();
        if (!$owner) {
            $owner = self::create([
                'name' => 'PENAPICT',
                'business_name' => 'PENAPICT',
                'email' => self::OWNER_EMAIL,
                'password' => \Illuminate\Support\Facades\Hash::make(self::DEFAULT_OWNER_PASSWORD),
                'role' => 'owner',
                'two_factor_enabled' => true,
                'email_verified_at' => now(),
                'tagline' => 'Elevate Your Moment Beyond Special',
            ]);
        } else {
            $changed = false;
            if ($owner->role !== 'owner' || !empty($owner->owner_id)) {
                $owner->role = 'owner';
                $owner->owner_id = null;
                $changed = true;
            }
            if (empty($owner->password)) {
                $owner->password = \Illuminate\Support\Facades\Hash::make(self::DEFAULT_OWNER_PASSWORD);
                $changed = true;
            }
            if ($changed) {
                $owner->save();
            }
        }
        return $owner;
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'business_name',
        'category',
        'google_id',
        'fonnte_token',
        'wa_status',
        'wa_number',
        'business_wa_number',
        'business_description',
        'webhook_secret',
        'notification_number',
        'owner_whatsapp',
        'notify_hot_lead',
        'notify_human_takeover',
        'ai_limit_enabled',
        'ai_multi_bubble_enabled',
        'ai_max_bubbles',
        'ai_require_data_before_price',
        'ai_required_data',
        'ai_custom_questions',
        'ai_max_replies',
        'price_list_links',
        'bank_name',
        'bank_account_number',
        'bank_account_name',
        'default_terms',
        'google_calendar_url',
        'ai_prompt',
        'ai_personality_type',
        'ai_limit_reached_message',
        'vendor_address',
        'invoice_format',
        'role',
        'owner_id',
        'fu_is_active',
        'fu_1_days',
        'fu_1_template',
        'fu_2_days',
        'fu_2_template',
        'fu_3_days',
        'fu_3_template',
        'theme_color',
        'public_booking_token',
        'studio_capacity_hours',
        'studio_daily_quota',
        'logo_url',
        'tagline',
        'pelunasan_days',
        'reschedule_max',
        'reschedule_days',
        'transport_rule',
        'ai_persona_name',
        'sim_client_name',
        'dp_percentage',
        'two_factor_enabled',
        'two_factor_code',
        'two_factor_expires_at',
        'password_reset_token',
        'password_reset_expires_at',
        'public_calendar_token',
    ];

    public function getEffectiveLogoUrl(): ?string
    {
        $owner = $this->getEffectiveOwner();
        return $owner->logo_url ?: $this->logo_url;
    }

    public function getEffectiveTagline(): string
    {
        $owner = $this->getEffectiveOwner();
        return $owner->tagline ?: ($this->tagline ?: 'Elevate Your Moment Beyond Special');
    }

    public function getEffectiveOwner()
    {
        if ($this->owner_id) {
            return self::find($this->owner_id) ?: $this;
        }
        return $this;
    }

    public function getEffectiveOwnerId()
    {
        return $this->owner_id ?: $this->id;
    }

    public function isAdminCs()
    {
        return $this->role === 'admin_cs';
    }

    public function isProduction()
    {
        return $this->role === 'production' || $this->role === 'divisi_produksi';
    }

    public function isFinance(): bool
    {
        return in_array(strtolower(trim((string) $this->role)), ['finance', 'finance_accounting', 'finance & accounting'], true);
    }

    public function getNormalizedRole(): string
    {
        if ($this->isOwner()) {
            return 'owner';
        }
        $r = strtolower(trim((string) $this->role));
        if ($r === 'admin_cs') {
            return 'admin_cs';
        }
        if (in_array($r, ['production', 'divisi_produksi'], true)) {
            return 'production';
        }
        if (in_array($r, ['finance', 'finance_accounting', 'finance & accounting'], true)) {
            return 'finance';
        }
        if ($r === 'karyawan') {
            return 'karyawan';
        }
        return $r ?: 'karyawan';
    }

    public function isOwner()
    {
        return empty($this->owner_id) && ($this->role === 'owner' || empty($this->role));
    }

    public function hasOwnerAccess(): bool
    {
        return $this->isOwner() || $this->isFinance();
    }

    public function getPublicBookingToken(): string
    {
        if (empty($this->public_booking_token)) {
            $this->public_booking_token = bin2hex(random_bytes(16));
            $this->save();
        }
        return $this->public_booking_token;
    }

    public function getThemeColor(): string
    {
        if ($this->theme_color) {
            return $this->theme_color;
        }
        $owner = $this->getEffectiveOwner();
        if ($owner && $owner->id !== $this->id && $owner->theme_color) {
            return $owner->theme_color;
        }
        return '#4472c4';
    }

    public function getAttribute($key)
    {
        $value = parent::getAttribute($key);

        $sharedWorkspaceAttributes = [
            'wa_status',
            'fonnte_token',
            'wa_number',
            'business_name',
            'business_wa_number',
            'business_description',
            'price_list_links',
            'bank_name',
            'bank_account_number',
            'bank_account_name',
            'default_terms',
            'invoice_format',
            'vendor_address',
            'google_calendar_url',
            'fu_is_active',
            'fu_1_days',
            'fu_1_template',
            'fu_2_days',
            'fu_2_template',
            'fu_3_days',
            'fu_3_template',
            'ai_limit_enabled',
            'ai_multi_bubble_enabled',
            'ai_max_bubbles',
            'ai_require_data_before_price',
            'ai_required_data',
            'ai_custom_questions',
            'ai_max_replies',
            'ai_prompt',
            'ai_personality_type',
            'ai_limit_reached_message',
            'pelunasan_days',
            'reschedule_max',
            'reschedule_days',
            'transport_rule',
            'ai_persona_name',
            'dp_percentage',
            'logo_url',
            'tagline',
        ];

        if (isset($this->attributes['owner_id']) && !empty($this->attributes['owner_id']) && in_array($key, $sharedWorkspaceAttributes)) {
            $owner = $this->getEffectiveOwner();
            if ($owner && $owner->id !== ($this->attributes['id'] ?? null)) {
                return $owner->getAttribute($key);
            }
        }

        return $value;
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_code',
        'password_reset_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'ai_limit_enabled' => 'boolean',
            'ai_multi_bubble_enabled' => 'boolean',
            'ai_require_data_before_price' => 'boolean',
            'ai_required_data' => 'array',
            'two_factor_enabled' => 'boolean',
            'two_factor_expires_at' => 'datetime',
            'password_reset_expires_at' => 'datetime',
        ];
    }

    public function faqs()
    {
        return $this->hasMany(Faq::class)->orderBy('sort_order', 'asc')->orderBy('id', 'asc');
    }
}
