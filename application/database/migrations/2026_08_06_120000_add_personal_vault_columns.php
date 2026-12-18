<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-user Personal Vault (EIP-1167 clone) tracking. Coexists with the shared
 * FinexVault columns already added — existing investments keep using those;
 * this is only populated once a user's vault is deployed on first new-style
 * slot activation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'vault_address')) {
                $table->string('vault_address', 42)->nullable()->index()->after('chain_registered');
            }
            if (!Schema::hasColumn('users', 'vault_deployed_at')) {
                $table->dateTime('vault_deployed_at')->nullable()->after('vault_address');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach (['vault_address', 'vault_deployed_at'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
