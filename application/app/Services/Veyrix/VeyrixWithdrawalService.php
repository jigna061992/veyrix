<?php

namespace App\Services\Veyrix;

use App\Models\User;
use App\Models\VeyrixWithdrawal;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Veyrix withdrawal (PDF §11): every withdrawal has a 5% deduction
 * ($100 -> $95). The full amount is debited from the income wallet
 * (ewallet_logs, txn_type 2); the deduction stays with the company.
 *
 * Demo mode: the net amount is paid into the member's Mock USDT wallet with a
 * demo tx hash — no blockchain. On-chain payout is not part of this build.
 */
class VeyrixWithdrawalService
{
    public function feePercent(): float
    {
        return (float) config('veyrix.withdrawal.fee_percent', 5);
    }

    public function minAmount(): float
    {
        return (float) config('veyrix.withdrawal.min_amount', 10);
    }

    public function balance(int $userId): float
    {
        return (float) app('App\Http\Controllers\Users\EarningWalletController')->getearningbalance($userId);
    }

    /** @return array{amount: float, fee: float, net: float, fee_percent: float} */
    public function preview(float $amount): array
    {
        $amount = round($amount, 4);
        $fee = round($amount * $this->feePercent() / 100, 4);

        return ['amount' => $amount, 'fee' => $fee, 'net' => round($amount - $fee, 4), 'fee_percent' => $this->feePercent()];
    }

    public function withdraw(User $user, float $amount): VeyrixWithdrawal
    {
        $mock = app(MockUsdtService::class);
        if (config('veyrix.payment_mode') === 'chain') {
            throw new RuntimeException('Nothing to withdraw: the Veyrix contract already paid every income straight to your wallet (after the 5% fee).');
        }
        if (!$mock->isDemoMode()) {
            throw new RuntimeException('On-chain withdrawal is not enabled yet. Switch VEYRIX_PAYMENT_MODE to demo.');
        }

        $amount = round($amount, 2);
        if ($amount < $this->minAmount()) {
            throw new RuntimeException('Minimum withdrawal is $'.number_format($this->minAmount(), 2).'.');
        }

        return DB::transaction(function () use ($user, $amount, $mock) {
            // Serialises this member's withdrawals so the balance cannot be spent twice.
            $locked = User::where('id', $user->id)->lockForUpdate()->firstOrFail();

            $balance = $this->balance((int) $locked->id);
            if ($amount > $balance + 0.00001) {
                throw new RuntimeException('Not enough income balance. Available: $'.number_format($balance, 2).'.');
            }

            $p = $this->preview($amount);
            $hash = $mock->demoTxHash();

            $log = app('App\Http\Controllers\Users\EarningWalletController')->addearningwalletlog(
                $locked->id, 2, 0,
                'Withdrawal $'.number_format($p['amount'], 2).' (-'.$this->pct($p['fee_percent']).' fee $'.number_format($p['fee'], 2).', received $'.number_format($p['net'], 2).')',
                $p['amount'], 0, 0, date('Y-m-d H:i:s')
            );

            $mock->credit((int) $locked->id, $p['net'], 'withdrawal', $hash,
                'Withdrawal from income wallet ($'.number_format($p['amount'], 2).' - '.$this->pct($p['fee_percent']).' fee)');

            return VeyrixWithdrawal::create([
                'user_id' => $locked->id,
                'amount' => $p['amount'],
                'fee_percent' => $p['fee_percent'],
                'fee' => $p['fee'],
                'net_amount' => $p['net'],
                'payment_mode' => 'demo',
                'status' => 'paid',
                'to_wallet' => 'Demo wallet (Mock USDT)',
                'tx_hash' => $hash,
                'ewallet_log_id' => $log->id ?? null,
            ]);
        });
    }

    protected function pct(float $p): string
    {
        return rtrim(rtrim(number_format($p, 3), '0'), '.').'%';
    }
}
