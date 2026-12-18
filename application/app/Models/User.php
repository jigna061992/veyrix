<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $primaryKey = 'id';

    protected $fillable = [
        'firstname',
        'lastname',
        'email',
        'username',
        'system_id',
        'user_name',
        'mobile',
        'country_code',
        'city',
        'leg',
        'referral_id',
        'referral_uplines',
        'registration_fee',
        'activation_status',
        'qualified_active_directs',
        'direct_roi_percent',
        'auto_upgrade_balance',
        'sponsor_wallet_total',
        'auto_upgrade_used',
        'current_slot',
        'next_slot',
        'chain_registered',
        'vault_address',
        'vault_deployed_at',
        'vault_auto_upgrade_balance',
        'vault_auto_upgrade_used',
    ];

    protected $hidden = [
        'password',
        'google_secret'
    ];

    protected $casts = [
        'password' => 'hashed',
        'qualified_active_directs' => 'integer',
        'direct_roi_percent' => 'float',
    ];

    // ---------------------------------------------------------------------------------------

    public function referral()
	{
		return $this->belongsTo(User::class, 'referral_id');
	}

}
