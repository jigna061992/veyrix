<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Veyrix Slot Module — one ROUND of a member's slot ID and its own tree
 * (2 + 4 + 8 + 16 = 30 places). cycle 1 = the purchase, 2.. = rebirths of the
 * SAME ID (same chain_node_id). A purchase row sits in the tree owner's round
 * row: parent_node_id = that row, position = 1..30.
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
        // IDs placed in this round of the tree (directs + spillover), position 1..30
        return $this->hasMany(self::class, 'parent_node_id')->orderBy('position');
    }
}
