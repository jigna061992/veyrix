<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Veyrix — audit trail of admin actions. */
class VeyrixAdminLog extends Model
{
    protected $table = 'veyrix_admin_logs';

    protected $fillable = ['admin_id', 'action', 'user_id', 'details'];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
