<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Veyrix Slot Module — one ID in a slot's 2-wide tree (a paid purchase or
 * an automatic rebirth). The node's own tree is its descendants up to 4
 * levels deep (2 + 4 + 8 + 16 = 30 positions).
 */
class VeyrixSlotNode extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_COMPLETED = 'completed';

    public const SOURCE_PURCHASE = 'purchase';
    public const SOURCE_REBIRTH = 'rebirth';

    protected $table = 'veyrix_slot_nodes';

    protected $fillable = [
        'user_id', 'slot_number', 'cycle', 'source', 'amount', 'sponsor_id',
        'parent_node_id', 'position', 'filled_count', 'level4_count',
        'rebirth_fund', 'rebirth_node_id', 'status', 'completed_at', 'purchase_id',
    ];

    protected $casts = [
        'completed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_node_id');
    }

    public function children()
    {
        // IDs placed in this ID's own tree (its owner's directs), position 1..30
        return $this->hasMany(self::class, 'parent_node_id')->orderBy('position');
    }
}
