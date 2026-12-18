<?php

namespace App\Services\Veyrix\Chain;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Chain mode (VEYRIX_PAYMENT_MODE=chain): the VeyrixCore contract takes every
 * payment and pays every commission / pool itself. This class only READS the
 * contract (eth_call). Laravel holds no private key and sends no transaction.
 */
class VeyrixChain
{
    protected ?ChainRpc $rpc = null;

    public function enabled(): bool
    {
        return config('veyrix.payment_mode') === 'chain' && ChainAbi::isAddress($this->coreAddress());
    }

    public function config(string $key, $default = null)
    {
        return config('veyrix.chain.'.$key, $default);
    }

    public function rpc(): ChainRpc
    {
        return $this->rpc ??= new ChainRpc((string) $this->config('rpc_url'));
    }

    public function coreAddress(): string
    {
        return strtolower((string) $this->config('core_address', ''));
    }

    public function usdtAddress(): string
    {
        return strtolower((string) $this->config('usdt_address', ''));
    }

    public function companyAddress(): string
    {
        return strtolower((string) $this->config('company_address', ''));
    }

    public function decimals(): int
    {
        return (int) $this->config('usdt_decimals', 18);
    }

    public function normalize(?string $wallet): string
    {
        return strtolower(trim(explode('-', (string) $wallet)[0]));
    }

    public function isCompany(?string $wallet): bool
    {
        return $this->companyAddress() !== '' && $this->normalize($wallet) === $this->companyAddress();
    }

    public function userByWallet(?string $wallet): ?User
    {
        $w = $this->normalize($wallet);
        if (!ChainAbi::isAddress($w)) {
            return null;
        }

        return User::whereRaw('LOWER(username) = ?', [$w])->first();
    }

    public function companyUser(): ?User
    {
        return $this->userByWallet($this->companyAddress());
    }

    /** The wallet a member must name as sponsor in register(): their Laravel sponsor, else the company. */
    public function sponsorWalletFor(User $user): string
    {
        $sponsor = (int) $user->referral_id > 0 ? User::find($user->referral_id) : null;

        return $sponsor ? $this->normalize($sponsor->username) : $this->companyAddress();
    }

    // ------------------------------------------------------------------ reads

    /** members(address) -> sponsor, id, maxSlot, directs (id 0 = not registered). */
    public function member(string $wallet): array
    {
        $w = ChainAbi::words($this->rpc()->ethCall($this->coreAddress(), ChainAbi::FN_MEMBERS.ChainAbi::encodeAddress($wallet)));
        if (count($w) < 4) {
            return ['sponsor' => null, 'id' => 0, 'max_slot' => 0, 'directs' => 0];
        }

        return [
            'sponsor' => ChainAbi::addressWord($w[0]),
            'id' => (int) ChainAbi::uint($w[1]),
            'max_slot' => (int) ChainAbi::uint($w[2]),
            'directs' => (int) ChainAbi::uint($w[3]),
        ];
    }

    public function usdtBalance(string $wallet): string
    {
        $r = $this->rpc()->ethCall($this->usdtAddress(), ChainAbi::FN_BALANCE_OF.ChainAbi::encodeAddress($wallet));

        return ChainAbi::toAmount(ChainAbi::uint($r), $this->decimals());
    }

    public function unpaid(string $wallet): string
    {
        $r = $this->rpc()->ethCall($this->coreAddress(), ChainAbi::FN_UNPAID.ChainAbi::encodeAddress($wallet));

        return ChainAbi::toAmount(ChainAbi::uint($r), $this->decimals());
    }

    protected function uintView(string $selector): string
    {
        return ChainAbi::uint($this->rpc()->ethCall($this->coreAddress(), $selector));
    }

    /** Contract totals for the admin page. */
    public function stats(): array
    {
        $amount = fn (string $sel) => ChainAbi::toAmount($this->uintView($sel), $this->decimals());
        $pending = ChainAbi::words($this->rpc()->ethCall($this->coreAddress(), ChainAbi::FN_PENDING));

        return [
            'block' => $this->rpc()->blockNumber(),
            'members' => (int) $this->uintView(ChainAbi::FN_MEMBER_COUNT),
            'contract_balance' => $this->usdtBalance($this->coreAddress()),
            'company_balance' => $this->usdtBalance($this->companyAddress()),
            'rebirth_funds' => $amount(ChainAbi::FN_TOTAL_FUNDS),
            'reserved_open' => $amount(ChainAbi::FN_RESERVED_OPEN),
            'queued' => $amount(ChainAbi::FN_QUEUED),
            'total_unpaid' => $amount(ChainAbi::FN_TOTAL_UNPAID),
            'pending_jobs' => isset($pending[0]) ? (int) ChainAbi::uint($pending[0]) : 0,
            'pending_rebirths' => isset($pending[1]) ? (int) ChainAbi::uint($pending[1]) : 0,
            'week_index' => (int) $this->uintView(ChainAbi::FN_WEEK_INDEX),
            'day_index' => (int) $this->uintView(ChainAbi::FN_DAY_INDEX),
        ];
    }

    // ------------------------------------------------------------------ sync state

    public function state(string $key, ?string $default = null): ?string
    {
        $v = DB::table('veyrix_chain_state')->where('key', $key)->value('value');

        return $v === null ? $default : (string) $v;
    }

    public function setState(string $key, ?string $value): void
    {
        DB::table('veyrix_chain_state')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now()]);
    }

    // ------------------------------------------------------------------ pages

    /** Settings the browser needs (window.veyrixChain). No secret in here. */
    public function jsConfig(): array
    {
        return [
            'enabled' => $this->enabled(),
            'chainId' => (int) $this->config('chain_id'),
            'chainName' => (string) $this->config('chain_name'),
            'rpcUrl' => (string) $this->config('wallet_rpc_url'),
            'nativeSymbol' => (string) $this->config('native_symbol', 'ETH'),
            'core' => $this->coreAddress(),
            'usdt' => $this->usdtAddress(),
            'decimals' => $this->decimals(),
            'company' => $this->companyAddress(),
            'faucetMax' => (int) $this->config('faucet_max', 10000),
            'explorerTxUrl' => (string) $this->config('explorer_tx_url', ''),
            'syncUrl' => url('/veyrix-chain/sync'),
        ];
    }

    public function weekStart(int $week): \Carbon\Carbon
    {
        // contract: week = (ts - 4 days) / 1 week -> weeks start Monday 00:00 UTC
        return \Carbon\Carbon::createFromTimestampUTC($week * 604800 + 4 * 86400);
    }

    public function dayStart(int $day): \Carbon\Carbon
    {
        return \Carbon\Carbon::createFromTimestampUTC($day * 86400);
    }
}
