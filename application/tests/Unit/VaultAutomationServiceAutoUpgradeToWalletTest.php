<?php

namespace Tests\Unit;

use App\Models\User;
use App\Models\UserStaked;
use App\Models\VaultAutomationLog;
use App\Services\Blockchain\PersonalVaultService;
use App\Services\Blockchain\VaultAutomationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery;
use Tests\TestCase;

/**
 * Reproduces the exact reported bug: A -> B -> 3 directs, B on Slot 2. B's
 * own Auto Upgrade fires from directs #2/#3 earmarking $40, activating Slot
 * 3 for B — and that $40 becomes A's own Position #1 on Slot 3 (a fresh
 * slot for A), which is an Income position. Before the fix,
 * tryVaultAutoUpgrade() always called PersonalVaultService::autoUpgrade()
 * (vault-to-vault), landing that $40 in A's VAULT regardless of position
 * type. After the fix, it previews the destination first — Income and
 * Retopup pay the resolved recipient's WALLET directly via payToWallet(),
 * fee-free; only Earmark still uses vault-to-vault autoUpgrade().
 *
 * The contract-level mechanics of payToWallet() are separately verified in
 * blockchain/test/PersonalVault.test.js (Hardhat) — this test is about the
 * DECISION logic: does tryVaultAutoUpgrade() actually choose payToWallet()
 * over autoUpgrade() when it should, and credit the right person.
 */
class VaultAutomationServiceAutoUpgradeToWalletTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(string $tag, ?int $referralId, int $currentSlot = 1): User
    {
        $user = new User();
        $user->username = 'test_'.$tag.'_'.uniqid();
        $user->referral_id = $referralId;
        $user->vault_address = 'vault_'.$tag;
        $user->current_slot = $currentSlot;
        $user->next_slot = $currentSlot + 1;
        $user->save();

        return $user;
    }

    public function test_bs_own_auto_upgrade_credits_a_via_wallet_not_vault(): void
    {
        $A = $this->makeUser('A', null);
        $B = $this->makeUser('B', $A->id);
        $direct1 = $this->makeUser('direct1', $B->id);
        $direct2 = $this->makeUser('direct2', $B->id);
        $direct3 = $this->makeUser('direct3', $B->id);

        // A already owns Slots 1-3 ($10+$20+$40) so they're the qualified
        // recipient for B's own Slot 3 activation.
        foreach ([10, 20, 40] as $paid) {
            $s = new UserStaked();
            $s->s_r_id = 0;
            $s->member_id = $A->id;
            $s->paid_amount = $paid;
            $s->save();
        }

        // B already owns Slots 1-2 ($10+$20) — "B is on Slot 2".
        foreach ([10, 20] as $paid) {
            $s = new UserStaked();
            $s->s_r_id = 0;
            $s->member_id = $B->id;
            $s->paid_amount = $paid;
            $s->save();
        }

        $vaultMock = Mockery::mock(PersonalVaultService::class);
        $vaultMock->shouldReceive('enabled')->andReturn(true);
        $vaultMock->shouldReceive('normalizeWallet')->andReturnUsing(fn ($u) => (string) $u);
        $vaultMock->shouldReceive('reconcileDeployedVault')->andReturnNull();
        $vaultMock->shouldReceive('getOnChainBalance')->with($B->vault_address)->andReturn(40.0);
        // The whole point of the fix: this Income credit must pay A's
        // WALLET, not go through a vault-to-vault autoUpgrade() call.
        $vaultMock->shouldReceive('payToWallet')
            ->once()
            ->with($B->vault_address, $A->username, 40.0)
            ->andReturn(['success' => true, 'txHash' => '0xPAYTOWALLETHASH']);
        $vaultMock->shouldNotReceive('autoUpgrade');
        $vaultMock->shouldNotReceive('ensureVaultDeployed');
        $this->app->instance(PersonalVaultService::class, $vaultMock);

        $svc = app(VaultAutomationService::class);

        // direct1's Slot 2 purchase = B's Position #1 = Income, already paid
        // directly to B's wallet (unrelated to this fix, matches real flow).
        $svc->handleDirectSlotPurchase($B, $direct1, 2, 20.0, 0, true, '0xDIRECT1');

        // direct2's Slot 2 purchase = B's Position #2 = Earmarked, normal vault flow.
        $svc->handleDirectSlotPurchase($B, $direct2, 2, 20.0);

        // direct3's Slot 2 purchase = B's Position #3 = ALSO earmarked ->
        // pushes B's earmark balance to $40 = Slot 3's price ->
        // tryVaultAutoUpgrade() fires automatically as a side effect, and
        // that's what this test is really about.
        $svc->handleDirectSlotPurchase($B, $direct3, 2, 20.0);

        // B genuinely advanced to Slot 3.
        $this->assertSame(3, $B->fresh()->current_slot);

        // B's own auto-upgrade log is tagged with A as the actual credited party.
        $autoUpgradeLog = VaultAutomationLog::where('user_id', $B->id)
            ->where('event_type', 'auto_upgrade_activate')
            ->first();
        $this->assertNotNull($autoUpgradeLog);
        $this->assertSame($A->id, $autoUpgradeLog->counterparty_id);
        $this->assertSame('0xPAYTOWALLETHASH', $autoUpgradeLog->onchain_tx_hash);
        $this->assertStringContainsString('credited to upline\'s wallet directly, no fee', $autoUpgradeLog->description);

        // A received a genuine Income credit on Slot 3, Position #1 — paid
        // directly, fee-free — not a vault credit.
        $incomeLog = VaultAutomationLog::where('user_id', $A->id)
            ->where('event_type', 'plain_credit_direct')
            ->where('slot_number', 3)
            ->first();
        $this->assertNotNull($incomeLog);
        $this->assertSame($B->id, $incomeLog->counterparty_id);
        $this->assertSame('0xPAYTOWALLETHASH', $incomeLog->onchain_tx_hash);
        $this->assertStringContainsString('Sponsor Income paid instantly, direct wallet-to-wallet, no fee', $incomeLog->description);

        // No stray 'plain_credit' (vault-routed) row for A on Slot 3 — the
        // old bug would have produced exactly this instead.
        $this->assertNull(
            VaultAutomationLog::where('user_id', $A->id)->where('event_type', 'plain_credit')->where('slot_number', 3)->first()
        );
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
