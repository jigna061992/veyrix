<?php

namespace App\Services\Blockchain;

use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use SWeb3\ABI;
use SWeb3\SWeb3;
use SWeb3\SWeb3_Contract;
use SWeb3\Utils;

/**
 * Personal Vault system — one EIP-1167 clone per user (FinexRegistry +
 * FinexPersonalVault implementation + FinexVaultFactory). Coexists with the
 * shared FinexVault (BlockchainService): existing investments finish there,
 * all new activity goes through this instead.
 *
 * Vault addresses are deterministic (CREATE2) — predictVault() returns the
 * correct address whether or not the vault has actually been deployed yet,
 * so the dashboard can always show it. Real on-chain deployment only happens
 * at first slot activation (deployVault()), not at registration.
 */
class PersonalVaultService
{
    protected ?SWeb3 $sweb3 = null;
    protected ?SWeb3_Contract $factoryContract = null;
    protected ?SWeb3_Contract $registryContract = null;

    /**
     * Every operator-signed on-chain call in this class (deployVault,
     * approveOperatorAllowance, creditIncome, withdraw, ensureVaultDeployed,
     * autoUpgrade, payToWallet) reads the operator wallet's nonce fresh via
     * RPC right before sending, with nothing coordinating them. Two of these
     * firing close together is the normal case, not an edge case — a
     * retopup cascade's payToWallet() hop and the buyer's own deployVault()
     * both fire from the same purchase request. If the RPC node hasn't yet
     * seen the first as pending, both reads return the SAME nonce and one
     * send fails or silently replaces the other.
     *
     * That's the real cause behind a member's vault_address staying empty
     * after a direct-wallet purchase — which then makes
     * StakeController::usesPersonalVault() wrongly route their NEXT slot
     * purchase onto the legacy shared FinexVault (no history for them
     * there), reverting "FinexVault: sequence" (real incident, confirmed
     * 2026-09-18, reproduced live for member 0x499a...3c19 activating Slot 2
     * right after a retopup-forwarded Slot 1 purchase).
     *
     * Fix: every operator send in this service now queues behind this one
     * shared lock — same Cache::lock() pattern VaultAutomationService
     * already uses for reservation locking — so nonces are always read and
     * used one at a time, never racing. Costs a little latency under
     * concurrent load, never a silently dropped transaction.
     */
    protected const OPERATOR_LOCK_KEY = 'personal-vault-operator-nonce';

    /**
     * @param  mixed  $timeoutFallback  Returned (matching each caller's own
     *                                  return shape) if another operator
     *                                  send is still holding the lock after
     *                                  the wait below — extremely rare, only
     *                                  under heavy concurrent on-chain load.
     */
    protected function withOperatorLock(callable $callback, $timeoutFallback)
    {
        try {
            // Both numbers must comfortably exceed how long the callback
            // itself can legitimately run — every callback ends with
            // waitForReceipt(), whose own worst case (primary RPC's 40x1.5s
            // retry window, plus BscScan and two fallback RPC nodes after
            // that) is up to ~75s. The lock's OWN ttl (first arg) used to be
            // 30s — SHORTER than that worst case — which meant Laravel could
            // treat the lock as expired and hand it to a second caller while
            // the first callback was still genuinely mid-transaction,
			// reopening the exact nonce race this lock exists to prevent.
            // block()'s wait (second arg) is a separate, looser number: how
            // long a QUEUED caller is willing to wait its turn — a retopup
            // cascade can legitimately queue 2-3 operator sends back to
            // back, so this has to survive more than one worst-case
            // waitForReceipt() ahead of it too (real incident: a fresh
            // Slot 1 purchase's own deployVault() still lost the race to a
            // slow-confirming retopup payToWallet() ahead of it in the
            // queue, timing out under the old 20s/30s pair — confirmed
            // 2026-09-19, a full day after this lock first shipped).
            return Cache::lock(self::OPERATOR_LOCK_KEY, 100)->block(90, $callback);
        } catch (LockTimeoutException $e) {
            Log::error('PersonalVaultService: operator lock timeout — too many concurrent on-chain operator calls queued', [
                'error' => $e->getMessage(),
            ]);
            return $timeoutFallback;
        }
    }

    public function enabled(): bool
    {
        return (bool) config('blockchain.enabled', false)
            && !empty(config('blockchain.personal_vaults.factory_address'))
            && !empty(config('blockchain.personal_vaults.registry_address'));
    }

    public function normalizeWallet(?string $username): string
    {
        if ($username === null || $username === '') {
            return '';
        }
        return strtolower(trim(explode('-', $username)[0]));
    }

    protected function sweb3(): SWeb3
    {
        if ($this->sweb3 !== null) {
            return $this->sweb3;
        }

        $this->sweb3 = new SWeb3((string) config('blockchain.rpc_url'));
        $this->sweb3->chainId = (int) config('blockchain.chain_id', 97);

        $operatorKey = (string) config('blockchain.operator_key');
        if ($operatorKey !== '') {
            if (str_starts_with($operatorKey, '0x')) {
                $operatorKey = substr($operatorKey, 2);
            }
            $operatorAddress = (string) config('blockchain.operator_address');
            $this->sweb3->setPersonalData($operatorAddress, $operatorKey);
        }

        return $this->sweb3;
    }

    protected function factory(): SWeb3_Contract
    {
        if ($this->factoryContract !== null) {
            return $this->factoryContract;
        }
        $abi = json_encode(config('blockchain.personal_vaults.factory_abi', []));
        $this->factoryContract = new SWeb3_Contract($this->sweb3(), config('blockchain.personal_vaults.factory_address'), $abi);
        return $this->factoryContract;
    }

    /**
     * Diagnostic: the factory address THIS environment's config actually
     * points to, and what implementation that specific factory instance
     * deploys new vaults from (Factory.implementation(), an immutable set
     * once at that factory's own deployment) — read live on-chain, never
     * assumed. Lets an admin confirm production is really pointed at the
     * factory that has payToWallet(), rather than trusting local config.
     */
    public function diagnostics(): array
    {
        $result = [
            'enabled' => $this->enabled(),
            'factory_address' => config('blockchain.personal_vaults.factory_address'),
            'registry_address' => config('blockchain.personal_vaults.registry_address'),
            'live_implementation' => null,
            'error' => null,
        ];

        if (!$this->enabled()) {
            return $result;
        }

        try {
            $call = $this->factory()->call('implementation');
            $result['live_implementation'] = $this->normalizeAddress($call->result ?? null);
        } catch (\Throwable $e) {
            $result['error'] = $e->getMessage();
        }

        return $result;
    }

    protected function registry(): SWeb3_Contract
    {
        if ($this->registryContract !== null) {
            return $this->registryContract;
        }
        $abi = json_encode(config('blockchain.personal_vaults.registry_abi', []));
        $this->registryContract = new SWeb3_Contract($this->sweb3(), config('blockchain.personal_vaults.registry_address'), $abi);
        return $this->registryContract;
    }

    protected function vaultContract(string $vaultAddress): SWeb3_Contract
    {
        $abi = json_encode(config('blockchain.personal_vaults.vault_abi', []));
        return new SWeb3_Contract($this->sweb3(), $vaultAddress, $abi);
    }

    protected ?ABI $factoryAbiObj = null;

    protected function factoryAbi(): ABI
    {
        if ($this->factoryAbiObj !== null) {
            return $this->factoryAbiObj;
        }
        $abi = new ABI();
        $abi->Init(json_encode(config('blockchain.personal_vaults.factory_abi', [])));
        $this->factoryAbiObj = $abi;
        return $abi;
    }

    /**
     * Verify a user-submitted Factory.invest() transaction and extract what
     * was actually purchased, mirroring BlockchainService::verifyInvestData()
     * for the old shared vault. Same '0x'-prefix-stripping fix applies here —
     * ABI::DecodeEvent() doesn't strip it from indexed topics itself.
     */
    public function verifyInvestTransaction(string $hash): array
    {
        if (empty($hash)) {
            return ['success' => false, 'error' => 'hash required'];
        }

        $receipt = $this->waitForReceipt($hash);
        if ($receipt === null) {
            return ['success' => false, 'error' => 'transaction receipt not found', 'reason_code' => 'not_found'];
        }
        if (strtolower($receipt->status ?? '') !== '0x1') {
            return ['success' => false, 'verified' => false, 'error' => 'tx not successful or not found', 'reason_code' => 'reverted'];
        }

        $abi = $this->factoryAbi();
        $investedEvent = $abi->GetEvent('Invested');
        if (!$investedEvent) {
            return ['success' => false, 'error' => 'Invested event ABI missing'];
        }

        $factoryAddress = config('blockchain.personal_vaults.factory_address');

        // Same RPC log-indexing lag as verifyDirectTransfer() above — a
        // success receipt can still show up with `logs` not yet populated.
        // Re-pull and rescan a few more times before giving up.
        $investment = null;
        for ($attempt = 0; $attempt < 6; $attempt++) {
            foreach ($receipt->logs ?? [] as $log) {
                if (!isset($log->address) || strtolower($log->address) !== strtolower($factoryAddress)) {
                    continue;
                }
                if (!isset($log->topics[0]) || strtolower($log->topics[0]) !== strtolower($abi->GetSignatureFromEvent($investedEvent))) {
                    continue;
                }

                $decoded = $abi->DecodeEvent($investedEvent, $this->stripIndexedTopicPrefixes($log));
                // Same leading-zero-byte truncation as verifyDirectTransfer()
                // below — an address starting with 0x00 decodes one byte
                // short (e.g. 0x00fd... becomes 0xfd...) unless run back
                // through normalizeAddress() to restore the dropped byte.
                // Left unfixed, this misroutes as "Transaction wallet does
                // not match your login wallet" in StakeController for any
                // buyer whose own wallet happens to start with 0x00.
                $investment = [
                    'user' => $this->normalizeAddress($decoded->indexed['user'] ?? null),
                    'sponsorVault' => $this->normalizeAddress($decoded->indexed['sponsorVault'] ?? null),
                    'offchainStakeId' => isset($decoded->indexed['offchainStakeId']) ? (int) $decoded->indexed['offchainStakeId']->toString() : null,
                    'slotNumber' => isset($decoded->data->slotNumber) ? (int) $decoded->data->slotNumber->toString() : null,
                    'amount' => isset($decoded->data->amount) ? (float) Utils::fromWeiToString($decoded->data->amount, 'ether') : null,
                ];
                break 2;
            }

            if ($attempt < 5) {
                usleep(1500000);
                $receipt = $this->waitForReceipt($hash) ?? $receipt;
            }
        }

        if ($investment === null) {
            return ['success' => false, 'verified' => false, 'reason' => 'Invested event not found', 'txHash' => $hash, 'reason_code' => 'log_lag'];
        }

        return array_merge(['success' => true, 'verified' => true, 'txHash' => $hash], $investment);
    }

    protected ?ABI $erc20AbiObj = null;

    protected function erc20Abi(): ABI
    {
        if ($this->erc20AbiObj !== null) {
            return $this->erc20AbiObj;
        }
        $abi = new ABI();
        $abi->Init(json_encode([[
            'anonymous' => false,
            'inputs' => [
                ['indexed' => true, 'name' => 'from', 'type' => 'address'],
                ['indexed' => true, 'name' => 'to', 'type' => 'address'],
                ['indexed' => false, 'name' => 'value', 'type' => 'uint256'],
            ],
            'name' => 'Transfer',
            'type' => 'event',
        ]]));
        $this->erc20AbiObj = $abi;
        return $abi;
    }

    /**
     * Verify a plain ERC20 transfer() the buyer sent straight to the
     * sponsor's own wallet — the fee-free alternative to
     * verifyInvestTransaction() for a purchase that
     * VaultAutomationService::previewPurchaseDestination() determined would
     * be a plain-credit position. No custom contract involved at all here —
     * just the USDT token's own standard Transfer event, same shape/pattern
     * as verifyInvestTransaction() above.
     */
    public function verifyDirectTransfer(string $hash, string $expectedFrom, string $expectedTo, float $expectedAmount): array
    {
        if (empty($hash)) {
            return ['success' => false, 'error' => 'hash required'];
        }

        $receipt = $this->waitForReceipt($hash);
        if ($receipt === null) {
            return ['success' => false, 'error' => 'transaction receipt not found', 'reason_code' => 'not_found'];
        }
        if (strtolower($receipt->status ?? '') !== '0x1') {
            return ['success' => false, 'verified' => false, 'error' => 'tx not successful or not found', 'reason_code' => 'reverted'];
        }

        $usdtAddress = (string) config('blockchain.usdt_address');
        $abi = $this->erc20Abi();
        $transferEvent = $abi->GetEvent('Transfer');
        if (!$transferEvent) {
            return ['success' => false, 'error' => 'Transfer event ABI missing'];
        }

        $expectedFromNorm = strtolower($expectedFrom);
        $expectedToNorm = strtolower($expectedTo);

        // A receipt with status success can still come back with an empty or
        // partial `logs` array — the RPC node that answered
        // eth_getTransactionReceipt hasn't always finished indexing that
        // block's logs internally yet, especially a shared/public node under
        // load. waitForReceipt() above already stops polling the instant ANY
        // receipt object appears, so the first scan can run against
        // logs that just aren't populated yet even though the transfer
        // genuinely happened (real incident: verification failing on a
        // confirmed MetaMask payment). Re-pull a fresh receipt and rescan a
        // few more times before concluding it truly isn't there.
        $found = null;
        for ($attempt = 0; $attempt < 6; $attempt++) {
            foreach ($receipt->logs ?? [] as $log) {
                if (!isset($log->address) || strtolower($log->address) !== strtolower($usdtAddress)) {
                    continue;
                }
                if (!isset($log->topics[0]) || strtolower($log->topics[0]) !== strtolower($abi->GetSignatureFromEvent($transferEvent))) {
                    continue;
                }

                $decoded = $abi->DecodeEvent($transferEvent, $this->stripIndexedTopicPrefixes($log));
                // The ABI decoder drops a leading zero byte off an address
                // that happens to start with one (e.g. 0x00fd... decodes as
                // 0xfd..., one hex digit short) — same truncation bug already
                // fixed for vault_address via normalizeAddress() elsewhere in
                // this class. Left unfixed here, verification permanently
                // fails (never just delayed) for the ~1-in-256 wallets whose
                // address starts with 0x00, misreported as a transient
                // "log_lag" retry-later error when it can never succeed no
                // matter how long anyone waits (real incident: a buyer paid
                // correctly, twice, and neither payment ever verified).
                $from = strtolower((string) ($this->normalizeAddress($decoded->indexed['from'] ?? null) ?? ''));
                $to = strtolower((string) ($this->normalizeAddress($decoded->indexed['to'] ?? null) ?? ''));
                $value = isset($decoded->data->value) ? (float) Utils::fromWeiToString($decoded->data->value, 'ether') : null;

                if ($from === $expectedFromNorm && $to === $expectedToNorm) {
                    $found = ['from' => $from, 'to' => $to, 'amount' => $value];
                    break 2;
                }
            }

            if ($attempt < 5) {
                usleep(1500000);
                $receipt = $this->waitForReceipt($hash) ?? $receipt;
            }
        }

        if ($found === null) {
            return ['success' => false, 'verified' => false, 'reason' => 'Transfer event not found for expected from/to', 'txHash' => $hash, 'reason_code' => 'log_lag'];
        }

        if ($found['amount'] === null || abs($found['amount'] - $expectedAmount) >= 0.0001) {
            return ['success' => false, 'verified' => false, 'reason' => 'Transfer amount does not match', 'txHash' => $hash, 'reason_code' => 'amount_mismatch'];
        }

        return array_merge(['success' => true, 'verified' => true, 'txHash' => $hash], $found);
    }

    /**
     * Factory.invest() deploys the buyer's own vault on-chain as a side effect
     * (so their future downlines have somewhere to pay into) — that happens
     * without Laravel ever calling deployVault() itself, so the operator
     * allowance auto-approve in that method never runs for them. Call this
     * after verifying any personal-vault investment to catch up: record the
     * address if missing, and approve the operator allowance if not done yet.
     */
    public function reconcileDeployedVault(User $user): ?string
    {
        $wallet = $this->normalizeWallet($user->username);
        if ($wallet === '') {
            return $user->vault_address;
        }

        $predicted = $this->predictVault($wallet);
        if (!$predicted || !$this->isDeployed($predicted)) {
            return $user->vault_address;
        }

        if (empty($user->vault_address)) {
            $user->vault_address = $predicted;
            $user->vault_deployed_at = $user->vault_deployed_at ?: now();
            $user->save();
            $this->approveOperatorAllowance($predicted);
        }

        return $user->vault_address;
    }

    /**
     * Same fix as BlockchainService::stripIndexedTopicPrefixes() — the vendor
     * ABI decoder needs indexed topics with their '0x' prefix already
     * stripped, unlike non-indexed data, which it strips itself.
     */
    protected function stripIndexedTopicPrefixes(\stdClass $log): \stdClass
    {
        $fixed = clone $log;
        $topics = $fixed->topics ?? [];
        foreach ($topics as $i => $topic) {
            if ($i === 0 || !is_string($topic)) {
                continue;
            }
            $topics[$i] = Utils::stripZero($topic);
        }
        $fixed->topics = $topics;
        return $fixed;
    }

    /**
     * Same dual-key-array workaround as BlockchainService::abiParams() — the
     * vendor ABI encoder's positional lookup fails on any literal 0 value
     * unless both index and name keys point at the same value.
     */
    protected function abiParams(array $named): array
    {
        $params = [];
        $i = 0;
        foreach ($named as $key => $value) {
            $params[$i] = $value;
            $params[$key] = $value;
            $i++;
        }
        return $params;
    }

    /**
     * The address this user's vault has (or will have once deployed) —
     * deterministic, computable for free, correct either way.
     */
    public function predictVault(string $wallet): ?string
    {
        if (!$this->enabled() || $wallet === '') {
            return null;
        }

        // The factory's own predictVault() is CREATE2 math keyed on the
        // FACTORY'S OWN ADDRESS (Clones.predictDeterministicAddress(...,
        // address(this))) — it does NOT check the registry first, unlike
        // deployVault() which does (registry.vaultOf(user) before falling
        // back to a fresh CREATE2 deploy). That asymmetry means any time the
        // factory contract gets redeployed (e.g. to add a new vault
        // function), predictVault() silently starts returning a DIFFERENT,
        // never-deployed address for every wallet whose vault was actually
        // deployed under the OLD factory — while invest()'s internal
        // deployVault() call still correctly finds and uses the REAL,
        // already-registered vault via the registry. The buyer ends up
        // approving the wrong (freshly-computed, non-existent) address and
        // invest() reverts with ERC20InsufficientAllowance every time,
        // deterministically, for anyone under a sponsor whose vault predates
        // the current factory. Always check the registry first here too, so
        // an existing vault's real address is what gets predicted/approved,
        // exactly matching what deployVault() will actually use.
        $registered = $this->registeredVault($wallet);
        if ($registered !== null) {
            return $registered;
        }

        // A view call against a flaky public testnet RPC can come back without
        // ->result (rate-limited/erroring node) without necessarily throwing —
        // that previously fell through the `?? null` silently, with nothing
        // logged, breaking the buy-robo page for that one load with no trace
        // of why. Retry a few times and log if every attempt comes up empty.
        $lastRaw = null;
        for ($i = 0; $i < 4; $i++) {
            try {
                $result = $this->factory()->call('predictVault', $this->abiParams(['user' => $wallet]));
                if (isset($result->result) && $result->result !== null) {
                    return $this->normalizeAddress($result->result);
                }
                $lastRaw = $result;
            } catch (\Throwable $e) {
                $lastRaw = $e->getMessage();
            }
            if ($i < 3) {
                usleep(300000);
            }
        }

        Log::warning('PersonalVaultService predictVault got no result after retries', ['wallet' => $wallet, 'last' => $lastRaw]);
        return null;
    }

    /**
     * SWeb3's ABI decoder routes `address`-typed contract outputs through a
     * BigNumber conversion that silently drops a leading zero NIBBLE — an
     * address like 0x09dba...bd6a comes back as 0x9dba...bd6a, one hex
     * character short. Invisible for most addresses (only ~1/16 start with
     * a zero nibble), but breaks everything downstream: BSC's own JSON-RPC
     * node rejects odd-length address arguments outright with a decode
     * error (isDeployed() then silently and permanently reports "not
     * deployed" for a vault that's actually live — the exact bug behind a
     * real member seeing "Not yet deployed" on an account that had
     * genuinely already activated). Left-pad back to the full 20 bytes so
     * every address leaving this service is always well-formed.
     */
    protected function normalizeAddress(?string $address): ?string
    {
        if ($address === null || $address === '') {
            return $address;
        }
        $hex = str_starts_with($address, '0x') || str_starts_with($address, '0X') ? substr($address, 2) : $address;
        $hex = str_pad($hex, 40, '0', STR_PAD_LEFT);

        return '0x'.strtolower($hex);
    }

    /**
     * Registry.vaultOf(user) — the durable, factory-independent record of a
     * wallet's real deployed vault address (a public mapping, unaffected by
     * which factory instance is currently configured). Returns null if
     * nothing is registered yet (address(0) on-chain) rather than the zero
     * address, so callers can tell "no vault yet" apart from a real result.
     */
    protected function registeredVault(string $wallet): ?string
    {
        try {
            $result = $this->registry()->call('vaultOf', $this->abiParams(['' => $wallet]));
            $address = $this->normalizeAddress($result->result ?? null);
            if ($address === null) {
                return null;
            }
            if (strtolower($address) === '0x0000000000000000000000000000000000000000') {
                return null;
            }

            return $address;
        } catch (\Throwable $e) {
            Log::warning('PersonalVaultService registeredVault lookup failed: '.$e->getMessage(), ['wallet' => $wallet]);

            return null;
        }
    }

    public function isDeployed(string $vaultAddress): bool
    {
        // Same flaky-public-RPC pattern as predictVault() — a single failed
        // eth_getCode call used to read as "not deployed" and made
        // reconcileDeployedVault() silently skip recording an address that
        // really was already live on-chain. Retry before giving up.
        for ($i = 0; $i < 4; $i++) {
            try {
                $code = $this->sweb3()->call('eth_getCode', [$vaultAddress, 'latest']);
                if (isset($code->result) && $code->result !== null) {
                    $hex = $code->result;
                    return $hex !== '0x' && $hex !== '0x0';
                }
            } catch (\Throwable $e) {
                // fall through and retry
            }
            if ($i < 3) {
                usleep(300000);
            }
        }

        return false;
    }

    /**
     * Deploy this user's vault on-chain if it doesn't exist yet. Idempotent.
     * Call at first slot activation, not at registration (gas efficiency —
     * most registrations never convert).
     */
    public function deployVault(User $user): array
    {
        if (!$this->enabled()) {
            return ['success' => false, 'error' => 'personal vault system not configured'];
        }

        $wallet = $this->normalizeWallet($user->username);
        if ($wallet === '') {
            return ['success' => false, 'error' => 'no wallet'];
        }

        if (!empty($user->vault_address)) {
            return ['success' => true, 'vault_address' => $user->vault_address, 'skipped' => true];
        }

        $sponsorWallet = '0x0000000000000000000000000000000000000000';
        if ((int) $user->referral_id > 0) {
            $sponsor = User::find($user->referral_id);
            if ($sponsor) {
                $sponsorWallet = $this->normalizeWallet($sponsor->username) ?: $sponsorWallet;
            }
        }

        $result = $this->withOperatorLock(function () use ($user, $wallet, $sponsorWallet) {
            try {
                $nonce = $this->sweb3()->getNonce(config('blockchain.operator_address'));
                $params = $this->abiParams(['user' => $wallet, 'sponsor' => $sponsorWallet]);
                $result = $this->factory()->send('deployVault', $params, ['nonce' => $nonce]);

                if (!is_object($result) || !isset($result->result)) {
                    return ['success' => false, 'error' => 'eth_sendRawTransaction failed', 'raw' => $result];
                }

                $txHash = $result->result;
                $receipt = $this->waitForReceipt($txHash);
                if ($receipt === null || strtolower($receipt->status ?? '') !== '0x1') {
                    return ['success' => false, 'error' => 'deployVault transaction failed', 'txHash' => $txHash];
                }

                $vaultAddress = $this->predictVault($wallet);
                if ($vaultAddress) {
                    $user->vault_address = $vaultAddress;
                    $user->vault_deployed_at = now();
                    $user->save();
                }

                return ['success' => true, 'vault_address' => $vaultAddress, 'txHash' => $txHash];
            } catch (\Throwable $e) {
                Log::error('PersonalVaultService deployVault failed: '.$e->getMessage());
                return ['success' => false, 'error' => $e->getMessage()];
            }
        }, ['success' => false, 'error' => 'operator busy, please retry']);

        // Outside the lock above — approveOperatorAllowance() takes the same
        // lock itself (it has its own direct callers too), and Cache::lock()
        // is not reentrant: calling it again from inside an already-held
        // lock's callback would deadlock.
        if (($result['success'] ?? false) && !empty($result['vault_address'])) {
            // creditIncome() has the operator's own wallet pull USDT into this
            // specific vault contract — a brand-new vault has zero allowance
            // from the operator, since ERC20 allowance is per-spender-address
            // and every vault is its own address. Approve once here so every
            // future creditIncome() call for this vault just works.
            $this->approveOperatorAllowance($result['vault_address']);
        }

        return $result;
    }

    protected function approveOperatorAllowance(string $vaultAddress): void
    {
        $this->withOperatorLock(function () use ($vaultAddress) {
            try {
                $erc20Abi = json_encode([[
                    'inputs' => [['name' => 'spender', 'type' => 'address'], ['name' => 'amount', 'type' => 'uint256']],
                    'name' => 'approve',
                    'outputs' => [['name' => '', 'type' => 'bool']],
                    'stateMutability' => 'nonpayable',
                    'type' => 'function',
                ]]);
                $usdt = new SWeb3_Contract($this->sweb3(), config('blockchain.usdt_address'), $erc20Abi);
                $nonce = $this->sweb3()->getNonce(config('blockchain.operator_address'));
                // True max-uint256 (78 digits) silently overflows this library's
                // BigNumber handling — the tx succeeds but sets a wrong/zero
                // allowance. 1,000,000 USDT is far more than any realistic income
                // top-up needs and stays well inside proven-safe number ranges.
                $largeAllowance = Utils::toWeiString('1000000', 'ether');
                $result = $usdt->send('approve', $this->abiParams(['spender' => $vaultAddress, 'amount' => $largeAllowance]), ['nonce' => $nonce]);
                if (is_object($result) && isset($result->result)) {
                    $receipt = $this->waitForReceipt($result->result);
                    if ($receipt === null || strtolower($receipt->status ?? '') !== '0x1') {
                        Log::warning('PersonalVaultService approve tx did not confirm', ['vault' => $vaultAddress, 'txHash' => $result->result]);
                    }
                } else {
                    Log::warning('PersonalVaultService approve send() failed', ['vault' => $vaultAddress, 'raw' => $result]);
                }
            } catch (\Throwable $e) {
                Log::warning('PersonalVaultService approveOperatorAllowance failed: '.$e->getMessage());
            }

            return null;
        }, null);
    }

    /**
     * Live on-chain figures for the dashboard: address, balance, business
     * received, income credited, withdrawn, remaining. Safe to call even
     * before deployment — reads simply come back as zero.
     */
    public function getVaultStats(User $user): array
    {
        $wallet = $this->normalizeWallet($user->username);
        $vaultAddress = $user->vault_address ?: $this->predictVault($wallet);

        $stats = [
            'vault_address' => $vaultAddress,
            'deployed' => false,
            'balance' => 0.0,
            'total_business_received' => 0.0,
            'total_income_credited' => 0.0,
            'total_withdrawn' => 0.0,
            'total_auto_upgraded' => 0.0,
            'total_sent' => 0.0,
            'remaining' => 0.0,
        ];

        if (!$this->enabled() || !$vaultAddress) {
            return $stats;
        }

        $stats['deployed'] = $this->isDeployed($vaultAddress);
        if (!$stats['deployed']) {
            return $stats;
        }

        try {
            $vault = $this->vaultContract($vaultAddress);
            $balance = $vault->call('balance');
            $business = $vault->call('totalBusinessReceived');
            $income = $vault->call('totalIncomeCredited');
            $withdrawn = $vault->call('totalWithdrawn');
            // Virtually everything this vault ever pays out — Income,
            // Retopup, and Auto-Upgrade — leaves via payToWallet()/
            // autoUpgrade(), which increment totalAutoUpgraded, NOT
            // totalWithdrawn (that only tracks the old manual withdraw()
            // flow, effectively unused now that all income pays out
            // wallet-to-wallet directly — see withdrawal.blade.php's
            // commented-out manual withdrawal form). Without this, "money
            // sent" showed $0 even for a vault that had genuinely paid out
            // its entire balance.
            $autoUpgraded = $vault->call('totalAutoUpgraded');

            $stats['balance'] = (float) Utils::fromWeiToString($balance->result, 'ether');
            $stats['total_business_received'] = (float) Utils::fromWeiToString($business->result, 'ether');
            $stats['total_income_credited'] = (float) Utils::fromWeiToString($income->result, 'ether');
            $stats['total_withdrawn'] = (float) Utils::fromWeiToString($withdrawn->result, 'ether');
            $stats['total_auto_upgraded'] = (float) Utils::fromWeiToString($autoUpgraded->result, 'ether');
            $stats['total_sent'] = $stats['total_withdrawn'] + $stats['total_auto_upgraded'];
            $stats['remaining'] = $stats['balance'];
        } catch (\Throwable $e) {
            Log::warning('PersonalVaultService getVaultStats failed: '.$e->getMessage());
        }

        return $stats;
    }

    /**
     * Operator tops a vault up with real USDT for Laravel-computed earned
     * income (Daily ROI, Level ROI, Auto-Upgrade) — mirrors
     * BlockchainService::syncIncomeOnChain() for the shared vault.
     */
    public function creditIncome(User $user, float $amount, int $incomeType): array
    {
        if (!$this->enabled() || $amount <= 0 || empty($user->vault_address)) {
            return ['success' => false, 'error' => 'invalid'];
        }

        return $this->withOperatorLock(function () use ($user, $amount, $incomeType) {
            try {
                $wei = Utils::toWeiString(number_format($amount, 8, '.', ''), 'ether');
                $nonce = $this->sweb3()->getNonce(config('blockchain.operator_address'));
                $vault = $this->vaultContract($user->vault_address);
                $params = $this->abiParams(['amount' => $wei, 'incomeType' => $incomeType]);
                $result = $vault->send('creditIncome', $params, ['nonce' => $nonce]);

                if (!is_object($result) || !isset($result->result)) {
                    return ['success' => false, 'error' => 'eth_sendRawTransaction failed'];
                }
                $txHash = $result->result;
                $receipt = $this->waitForReceipt($txHash);
                if ($receipt === null || strtolower($receipt->status ?? '') !== '0x1') {
                    return ['success' => false, 'txHash' => $txHash, 'error' => 'creditIncome transaction failed'];
                }
                return ['success' => true, 'txHash' => $txHash];
            } catch (\Throwable $e) {
                Log::error('PersonalVaultService creditIncome failed: '.$e->getMessage());
                return ['success' => false, 'error' => $e->getMessage()];
            }
        }, ['success' => false, 'error' => 'operator busy, please retry']);
    }

    /**
     * Operator-executed withdrawal — Laravel has already validated eligibility
     * and the exact approved amount; the contract just re-checks real balance.
     */
    public function withdraw(User $user, float $grossAmount, int $offchainWithdrawalId): array
    {
        if (!$this->enabled() || $grossAmount <= 0 || empty($user->vault_address)) {
            return ['success' => false, 'error' => 'invalid'];
        }

        return $this->withOperatorLock(function () use ($user, $grossAmount, $offchainWithdrawalId) {
            try {
                $wei = Utils::toWeiString(number_format($grossAmount, 8, '.', ''), 'ether');
                $feeRecipient = config('blockchain.operator_address');
                $nonce = $this->sweb3()->getNonce(config('blockchain.operator_address'));
                $vault = $this->vaultContract($user->vault_address);
                $params = $this->abiParams([
                    'grossAmount' => $wei,
                    'offchainWithdrawalId' => $offchainWithdrawalId,
                    'feeRecipient' => $feeRecipient,
                ]);
                $result = $vault->send('withdraw', $params, ['nonce' => $nonce]);

                if (!is_object($result) || !isset($result->result)) {
                    return ['success' => false, 'error' => 'eth_sendRawTransaction failed'];
                }
                $txHash = $result->result;
                $receipt = $this->waitForReceipt($txHash);
                if ($receipt === null || strtolower($receipt->status ?? '') !== '0x1') {
                    return ['success' => false, 'txHash' => $txHash, 'error' => 'withdraw transaction failed'];
                }
                return ['success' => true, 'txHash' => $txHash];
            } catch (\Throwable $e) {
                Log::error('PersonalVaultService withdraw failed: '.$e->getMessage());
                return ['success' => false, 'error' => $e->getMessage()];
            }
        }, ['success' => false, 'error' => 'operator busy, please retry']);
    }

    /**
     * Deploy a vault for a raw wallet address that may not have a Laravel
     * User row at all (the company-wallet retopup fallback) — same
     * idempotent Factory.deployVault() call as deployVault(User), just not
     * coupled to a User model. Also used to make sure an eligible upline's
     * vault exists before autoUpgrade() forwards money into it.
     */
    public function ensureVaultDeployed(string $wallet, string $sponsorWallet = '0x0000000000000000000000000000000000000000'): ?string
    {
        if (!$this->enabled() || $wallet === '') {
            return null;
        }

        $predicted = $this->predictVault($wallet);
        if (!$predicted) {
            return null;
        }
        if ($this->isDeployed($predicted)) {
            return $predicted;
        }

        $deployed = $this->withOperatorLock(function () use ($wallet, $sponsorWallet) {
            try {
                $nonce = $this->sweb3()->getNonce(config('blockchain.operator_address'));
                $params = $this->abiParams(['user' => $wallet, 'sponsor' => $sponsorWallet]);
                $result = $this->factory()->send('deployVault', $params, ['nonce' => $nonce]);

                if (!is_object($result) || !isset($result->result)) {
                    Log::warning('PersonalVaultService ensureVaultDeployed send failed', ['wallet' => $wallet, 'raw' => $result]);
                    return false;
                }

                $receipt = $this->waitForReceipt($result->result);
                if ($receipt === null || strtolower($receipt->status ?? '') !== '0x1') {
                    Log::warning('PersonalVaultService ensureVaultDeployed tx failed', ['wallet' => $wallet, 'txHash' => $result->result]);
                    return false;
                }

                return true;
            } catch (\Throwable $e) {
                Log::error('PersonalVaultService ensureVaultDeployed failed: '.$e->getMessage());
                return false;
            }
        }, false);

        if (!$deployed) {
            return null;
        }

        // Outside the lock above — see the note on deployVault()'s own
        // approveOperatorAllowance() call for why (not reentrant).
        $this->approveOperatorAllowance($predicted);
        return $predicted;
    }

    /**
     * Move `amount` of a vault's OWN real balance to another registered
     * vault — used for both Auto Slot Upgrade (a user's own accumulated
     * direct-business balance funds their own next slot, forwarding to
     * their sponsor's vault) and Slot Retopup (a direct's payment is
     * forwarded past the immediate sponsor to an eligible upline). Same
     * on-chain function either way; the caller's bookkeeping is what tells
     * the two apart. Mirrors creditIncome()/withdraw() exactly.
     */
    public function autoUpgrade(string $fromVaultAddress, string $toVaultAddress, float $amount): array
    {
        if (!$this->enabled() || $amount <= 0 || $fromVaultAddress === '' || $toVaultAddress === '') {
            return ['success' => false, 'error' => 'invalid'];
        }

        return $this->withOperatorLock(function () use ($fromVaultAddress, $toVaultAddress, $amount) {
            try {
                $wei = Utils::toWeiString(number_format($amount, 8, '.', ''), 'ether');
                $nonce = $this->sweb3()->getNonce(config('blockchain.operator_address'));
                $vault = $this->vaultContract($fromVaultAddress);
                $params = $this->abiParams(['uplineVault' => $toVaultAddress, 'amount' => $wei]);
                $result = $vault->send('autoUpgrade', $params, ['nonce' => $nonce]);

                if (!is_object($result) || !isset($result->result)) {
                    return ['success' => false, 'error' => 'eth_sendRawTransaction failed'];
                }
                $txHash = $result->result;
                $receipt = $this->waitForReceipt($txHash);
                if ($receipt === null || strtolower($receipt->status ?? '') !== '0x1') {
                    return ['success' => false, 'txHash' => $txHash, 'error' => 'autoUpgrade transaction failed'];
                }
                return ['success' => true, 'txHash' => $txHash];
            } catch (\Throwable $e) {
                Log::error('PersonalVaultService autoUpgrade failed: '.$e->getMessage());
                return ['success' => false, 'error' => $e->getMessage()];
            }
        }, ['success' => false, 'error' => 'operator busy, please retry']);
    }

    /**
     * Move `amount` of a vault's OWN real balance straight to an arbitrary
     * WALLET, fee-free — the Auto Slot Upgrade counterpart to autoUpgrade()
     * above, for when the resulting credit should pay the recipient's normal
     * wallet directly (Income/Retopup rules) instead of landing in their
     * vault. Unlike autoUpgrade(), $toWallet does not have to be a
     * registered vault — requires a contract deployed from the updated
     * FinexPersonalVault implementation (payToWallet()); older vaults
     * deployed before that change don't have this function.
     */
    public function payToWallet(string $fromVaultAddress, string $toWallet, float $amount): array
    {
        if (!$this->enabled() || $amount <= 0 || $fromVaultAddress === '' || $toWallet === '') {
            return ['success' => false, 'error' => 'invalid'];
        }

        return $this->withOperatorLock(function () use ($fromVaultAddress, $toWallet, $amount) {
            try {
                $wei = Utils::toWeiString(number_format($amount, 8, '.', ''), 'ether');
                $nonce = $this->sweb3()->getNonce(config('blockchain.operator_address'));
                $vault = $this->vaultContract($fromVaultAddress);
                $params = $this->abiParams(['to' => $toWallet, 'amount' => $wei]);
                $result = $vault->send('payToWallet', $params, ['nonce' => $nonce]);

                if (!is_object($result) || !isset($result->result)) {
                    return ['success' => false, 'error' => 'eth_sendRawTransaction failed'];
                }
                $txHash = $result->result;
                $receipt = $this->waitForReceipt($txHash);
                if ($receipt === null || strtolower($receipt->status ?? '') !== '0x1') {
                    return ['success' => false, 'txHash' => $txHash, 'error' => 'payToWallet transaction failed'];
                }
                return ['success' => true, 'txHash' => $txHash];
            } catch (\Throwable $e) {
                Log::error('PersonalVaultService payToWallet failed: '.$e->getMessage());
                return ['success' => false, 'error' => $e->getMessage()];
            }
        }, ['success' => false, 'error' => 'operator busy, please retry']);
    }

    /**
     * Real on-chain USDT balance of a vault, in whole USDT (not wei) —
     * used to sanity-check an off-chain eligibility ledger against reality
     * before spending (e.g. a prior withdrawal can leave the ledger's
     * "available" figure higher than what's actually still sitting in the
     * vault).
     */
    public function getOnChainBalance(string $vaultAddress): float
    {
        if (!$this->enabled() || $vaultAddress === '') {
            return 0.0;
        }
        try {
            $result = $this->vaultContract($vaultAddress)->call('balance');
            return (float) Utils::fromWeiToString($result->result, 'ether');
        } catch (\Throwable $e) {
            Log::warning('PersonalVaultService getOnChainBalance failed: '.$e->getMessage());
            return 0.0;
        }
    }

    /**
     * Alternate public BSC mainnet RPC endpoints, tried ONLY after the
     * configured primary (blockchain.rpc_url) has already given up — a real
     * incident (2026-09-11) showed a genuinely-mined, BscScan-confirmed
     * transaction still reported "not found" after the full 60s primary
     * retry window, which a single shared/free RPC node's own indexing lag
     * or load-balanced backend inconsistency can cause on its own (the
     * primary node itself is fine most of the time — this is a last-resort
     * second opinion, not a replacement for it).
     */
    protected const FALLBACK_RPC_URLS = [
        'https://bsc-dataseed.binance.org/',
        'https://rpc.ankr.com/bsc',
    ];

    protected function waitForReceipt(string $txHash): ?\stdClass
    {
        $web3 = $this->sweb3();
        // Public mainnet RPC nodes can lag a freshly-mined block by well over
        // 5 seconds, so retry for up to ~60s (40 x 1.5s) before giving up —
        // a short window here previously caused real, already-mined
        // transactions to be reported as "not found".
        for ($i = 0; $i < 40; $i++) {
            try {
                $receiptResponse = $web3->getTransactionReceipt($txHash);
            } catch (\Throwable $e) {
                $receiptResponse = null;
            }
            if (isset($receiptResponse->result) && $receiptResponse->result !== null) {
                return $receiptResponse->result;
            }
            usleep(1500000);
        }

        // BscScan's own indexer is a completely independent source from any
        // RPC node (different infrastructure entirely) — try it first among
        // the fallbacks, but only if a key is actually configured (BscScan's
        // API — now unified under Etherscan API V2 — has required a key for
        // every chain, including plain proxy reads, since the old anonymous
        // V1 access was deprecated). Silently skipped if unset; nothing
        // breaks either way.
        $bscscanKey = (string) env('BSCSCAN_API_KEY', '');
        if ($bscscanKey !== '') {
            for ($i = 0; $i < 3; $i++) {
                $receipt = $this->bscscanGetTransactionReceipt($bscscanKey, $txHash);
                if ($receipt !== null) {
                    Log::warning("PersonalVaultService waitForReceipt: primary RPC missed it, found via BscScan API: {$txHash}");
                    return $receipt;
                }
                usleep(1500000);
            }
        }

        // Try a couple of independent public RPC nodes directly (plain
        // eth_getTransactionReceipt, no SWeb3 instance needed for a single
        // read) before concluding it's truly not found. A DIFFERENT node's
        // own indexing lag is independent of the primary's, so this catches
        // the case where specifically the configured RPC (not the
        // transaction) is the problem.
        foreach (self::FALLBACK_RPC_URLS as $fallbackUrl) {
            for ($i = 0; $i < 3; $i++) {
                $receipt = $this->rawGetTransactionReceipt($fallbackUrl, $txHash);
                if ($receipt !== null) {
                    Log::warning("PersonalVaultService waitForReceipt: primary RPC missed it, found via fallback {$fallbackUrl}: {$txHash}");
                    return $receipt;
                }
                usleep(1500000);
            }
        }

        Log::warning("PersonalVaultService waitForReceipt: gave up after 60s + fallbacks, tx not found: {$txHash}");
        return null;
    }

    /**
     * eth_getTransactionReceipt via BscScan's own "proxy" module (its
     * indexer, not a raw RPC node) — Etherscan API V2, chainid=56 for BSC.
     * Returns the exact same receipt shape a raw JSON-RPC call would, so the
     * caller (waitForReceipt()) doesn't need to know which source answered.
     */
    protected function bscscanGetTransactionReceipt(string $apiKey, string $txHash): ?\stdClass
    {
        try {
            $response = \Illuminate\Support\Facades\Http::timeout(8)->get('https://api.etherscan.io/v2/api', [
                'chainid' => 56,
                'module' => 'proxy',
                'action' => 'eth_getTransactionReceipt',
                'txhash' => $txHash,
                'apikey' => $apiKey,
            ]);
            $result = $response->json('result');
            return (is_array($result) && !empty($result)) ? json_decode(json_encode($result)) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Plain eth_getTransactionReceipt HTTP JSON-RPC call against an
     * arbitrary node — used only by waitForReceipt()'s fallback path above,
     * where spinning up a whole second SWeb3/signing instance would be
     * overkill for a single read.
     */
    protected function rawGetTransactionReceipt(string $rpcUrl, string $txHash): ?\stdClass
    {
        try {
            $response = \Illuminate\Support\Facades\Http::timeout(8)->post($rpcUrl, [
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'eth_getTransactionReceipt',
                'params' => [$txHash],
            ]);
            $result = $response->json('result');
            return $result !== null ? json_decode(json_encode($result)) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
