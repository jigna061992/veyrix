<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Splits the single continuous position counter into two independent
 * counters: purchase_count (earmark phase, pre-advance) and retopup_count
 * (retopup phase, post-advance). Without this, a slot advanced early (e.g.
 * a manual My Slots purchase instead of the earmark completing naturally)
 * left the retopup phase inheriting leftover count from the earmark phase,
 * misfiring the every-3rd-purchase retopup check and forwarding a direct's
 * payment away instead of crediting the sponsor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vault_slot_retopup_counters', function (Blueprint $table) {
            if (!Schema::hasColumn('vault_slot_retopup_counters', 'retopup_count')) {
                $table->unsignedBigInteger('retopup_count')->default(0)->after('purchase_count');
            }
        });
    }

    public function down(): void
    {
        Schema::table('vault_slot_retopup_counters', function (Blueprint $table) {
            if (Schema::hasColumn('vault_slot_retopup_counters', 'retopup_count')) {
                $table->dropColumn('retopup_count');
            }
        });
    }
};
