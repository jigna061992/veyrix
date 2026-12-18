<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Veyrix — One Stroke qualification (Slots 1–7 together) and its 2x cap. */
class VeyrixOneStroke extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_COMPLETED = 'completed';

    protected $table = 'veyrix_one_stroke';

    protected $fillable = [
        'user_id', 'amount', 'cap', 'earned', 'status', 'qualified_at', 'completed_at',
    ];

    protected $casts = [
        'qualified_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
