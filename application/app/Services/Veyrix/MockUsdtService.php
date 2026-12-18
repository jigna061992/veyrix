<?php

namespace App\Services\Veyrix;

use App\Models\User;
use App\Models\VeyrixMockUsdtLedger;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Veyrix demo mode — Mock USDT wallet per member, kept in the database.
 * Stands in for the member's real BEP20 wallet: the faucet fills it, slot
 * purchases are paid from it. No blockchain call is ever made.
 */
class MockUsdtService
{
    public function isDemoMode(): bool
    {
        return config('veyrix.payment_mode', 'demo') === 'demo';
    }

    public function balance(int $userId): float
    {
        $last = VeyrixMockUsdtLedger::where('user_id', $userId)->orderBy('id', 'desc')->value('balance_after');

        return round((float) ($last ?? 0), 4);
    }

    public function faucet(User $user, float $amount): VeyrixMockUsdtLedger
    {
        $max = (float) config('veyrix.mock_usdt.faucet_max_per_request', 10000);
        if ($amount <= 0 || $amount > $max) {
            throw new RuntimeException('Faucet amount must be between 1 and '.number_format($max, 0).' USDT.');
        }

        return DB::transaction(fn () => $this->move($user->id, VeyrixMockUsdtLedger::CREDIT, 'faucet', $amount, null, 'Demo faucet'));
    }

    /** Call inside a DB transaction. Throws when the balance is too low. */
    public function debit(int $userId, float $amount, string $reason, ?string $reference, string $description): VeyrixMockUsdtLedger
    {
        return $this->move($userId, VeyrixMockUsdtLedger::DEBIT, $reason, $amount, $reference, $description);
    }

    /** Call inside a DB transaction. */
    public function credit(int $userId, float $amount, string $reason, ?string $reference, string $description): VeyrixMockUsdtLedger
    {
        return $this->move($userId, VeyrixMockUsdtLedger::CREDIT, $reason, $amount, $reference, $description);
    }

    /** A random 0x… hash, so demo records look and behave like real ones. */
    public function demoTxHash(): string
    {
        return '0x'.bin2hex(random_bytes(32));
    }

    protected function move(int $userId, string $direction, string $reason, float $amount, ?string $reference, string $description): VeyrixMockUsdtLedger
    {
        $amount = round($amount, 4);
        if ($amount <= 0) {
            throw new RuntimeException('Invalid amount.');
        }

        // Serialises every movement of this member's wallet.
        User::where('id', $userId)->lockForUpdate()->first();

        $balance = $this->balance($userId);
        if ($direction === VeyrixMockUsdtLedger::DEBIT && $balance + 0.00001 < $amount) {
            throw new RuntimeException('Not enough Mock USDT. Balance: '.number_format($balance, 2).', needed: '.number_format($amount, 2).'. Use "Get Demo USDT" first.');
        }

        return VeyrixMockUsdtLedger::create([
            'user_id' => $userId,
            'direction' => $direction,
            'reason' => $reason,
            'amount' => $amount,
            'balance_after' => $direction === VeyrixMockUsdtLedger::DEBIT ? $balance - $amount : $balance + $amount,
            'reference' => $reference,
            'description' => $description,
        ]);
    }
}
