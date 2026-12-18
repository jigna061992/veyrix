<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Veyrix — admin-edited value that overrides config/veyrix.php (value is JSON). */
class VeyrixSetting extends Model
{
    protected $table = 'veyrix_settings';

    protected $fillable = ['key', 'value', 'updated_by'];
}
