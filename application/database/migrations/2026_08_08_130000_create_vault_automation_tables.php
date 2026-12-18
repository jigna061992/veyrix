<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Personal Vault automation — Auto Slot Upgrade + Slot Retopup. Deliberately
 * separate columns/tables from the legacy auto_upgrade_balance/auto_upgrade_used
 * (AutoUpgradeService), which belongs to the old shared-vault system's
 * different 2%/1% partial-diversion economics and must not be touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'vault_auto_upgrade_balance')) {
                $table->decimal('vault_auto_upgrade_balance', 18, 4)->default(0)->after('vault_deployed_at');
            }
            if (!Schema::hasColumn('users', 'vault_auto_upgrade_used')) {
                $table->decimal('vault_auto_upgrade_used', 18, 4)->default(0)->after('vault_auto_upgrade_balance');
            }
        });

        if (!Schema::hasTable('vault_slot_retopup_counters')) {
            Schema::create('vault_slot_retopup_counters', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedTinyInteger('slot_number');
                $table->unsignedBigInteger('purchase_count')->default(0);
                $table->timestamps();
                $table->unique(['user_id', 'slot_number'], 'vault_retopup_user_slot_unique');
            });
        }

        if (!Schema::hasTable('vault_automation_logs')) {
            Schema::create('vault_automation_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index(); // vault owner this event is about
                $table->string('event_type', 32); // direct_credit | retopup_forward | auto_upgrade_activate
                $table->unsignedTinyInteger('slot_number')->nullable();
                $table->decimal('amount', 18, 4)->default(0);
                $table->decimal('balance_after', 18, 4)->default(0);
                $table->unsignedBigInteger('counterparty_id')->nullable(); // direct who bought, or upline who received
                $table->unsignedBigInteger('stake_id')->nullable();
                $table->string('onchain_tx_hash', 100)->nullable();
                $table->string('description', 255)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vault_automation_logs');
        Schema::dropIfExists('vault_slot_retopup_counters');

        Schema::table('users', function (Blueprint $table) {
            foreach (['vault_auto_upgrade_balance', 'vault_auto_upgrade_used'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
