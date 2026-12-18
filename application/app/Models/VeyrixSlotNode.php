<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Veyrix Slot Module — one ID in a slot's SHARED 2-wide tree (a paid purchase
 * or an automatic rebirth). top_node_id + tree_index place it in the tree
 * (breadth first; children of i: 2i+1, 2i+2); parent_node_id = the ID right
 * above, position 1 = left / 2 = right. Its own 4 levels below it are
 * 2 + 4 + 8 + 16 = 30 spots.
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
        'parent_node_id', 'top_node_id', 'tree_index', 'position', 'filled_count', 'level4_count',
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
        // the 2 IDs right below (position 1 = left, 2 = right)
        return $this->hasMany(self::class, 'parent_node_id')->orderBy('position');
    }

    public function top()
    {
        return $this->belongsTo(self::class, 'top_node_id');
    }
}
