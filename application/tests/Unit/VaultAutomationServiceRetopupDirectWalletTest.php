<?php

namespace Tests\Unit;

use App\Models\User;
use App\Models\UserStaked;
use App\Models\VaultAutomationLog;
use App\Models\VaultSlotRetopupCounter;
use App\Services\Blockchain\PersonalVaultService;
use App\Services\Blockchain\VaultAutomationService;
use App\Services\DirectRoiService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery;
use Tests\TestCase;

/**
 * Retopup money no longer touches a vault at all — the buyer's own on-chain
 * transaction already paid the resolved final recipient's wallet directly
 * (StakeController::submitDirectWalletTxn(), verified against
 * VaultAutomationService::previewPurchaseDestination()'s retopup branch).
 * handleDirectSlotPurchase(..., paidDirectlyOnChain: true) must then replay
 * the same hop-by-hop retopup_forward/retopup_received log trail
 * forwardRetopup() would have written for a vault-routed retopup, WITHOUT
 * ever calling PersonalVaultService::autoUpgrade() — that's the whole point:
 * no vault-to-vault transfer needed since the real money already arrived in
 * one hop.
 */
class VaultAutomationServiceRetopupDirectWalletTest extends TestCase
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

    public function test_direct_wallet_retopup_writes_the_log_trail_without_any_vault_transfer(): void
    {
        $upline = $this->makeUser('upline', null);
        $sponsor = $this->makeUser('sponsor', $upline->id, 2); // already on Slot 2 — retopup-phase for Slot 1
        $buyer = $this->makeUser('buyer', $sponsor->id);

        // Seed sponsor's Slot-1 counter to retopup_count=2 so this purchase
        // (the 3rd) is a retopup position.
        $counter = new VaultSlotRetopupCounter();
        $counter->user_id = $sponsor->id;
        $counter->slot_number = 1;
        $counter->purchase_count = 0;
        $counter->retopup_count = 2;
        $counter->save();

        $vaultMock = Mockery::mock(PersonalVaultService::class);
        $vaultMock->shouldReceive('enabled')->andReturn(true);
        $vaultMock->shouldReceive('normalizeWallet')->andReturnUsing(fn ($u) => (string) $u);
        $vaultMock->shouldReceive('reconcileDeployedVault')->andReturnNull();
        // The whole point of the direct-wallet path: no vault-to-vault
        // transfer should ever be attempted for this purchase.
        $vaultMock->shouldNotReceive('autoUpgrade');
        $vaultMock->shouldNotReceive('ensureVaultDeployed');
        $this->app->instance(PersonalVaultService::class, $vaultMock);

        $roiMock = Mockery::mock(DirectRoiService::class);
        $roiMock->shouldReceive('countActiveDirects')->with($upline->id)->andReturn(3); // eligible
        $this->app->instance(DirectRoiService::class, $roiMock);

        // resolveSlotProgress() derives current_slot from real UserStaked
        // rows, not the users.current_slot column — give $sponsor Slot 1 +
        // Slot 2 purchases so they're genuinely already-advanced past Slot 1.
        foreach ([10, 20] as $paid) {
            $s = new UserStaked();
            $s->s_r_id = 0;
            $s->member_id = $sponsor->id;
            $s->paid_amount = $paid;
            $s->save();
        }

        $stake1 = new UserStaked();
        $stake1->s_r_id = 0;
        $stake1->member_id = $buyer->id;
        $stake1->paid_amount = 10;
        $stake1->save();

        $svc = app(VaultAutomationService::class);
        $svc->handleDirectSlotPurchase($sponsor, $buyer, 1, 10.0, 0, true, '0xDIRECTHASH');

        // sponsor forwards the retopup to upline (skipping any vault).
        $forward = VaultAutomationLog::where('user_id', $sponsor->id)
            ->where('event_type', 'retopup_forward')
            ->first();
        $this->assertNotNull($forward);
        $this->assertSame($upline->id, $forward->counterparty_id);
        $this->assertSame('0xDIRECTHASH', $forward->onchain_tx_hash);
        $this->assertStringContainsString('paid instantly, direct wallet-to-wallet, no fee', $forward->description);

        // upline receives it, tagged with the same tx hash.
        $received = VaultAutomationLog::where('user_id', $upline->id)
            ->where('event_type', 'retopup_received')
            ->first();
        $this->assertNotNull($received);
        $this->assertSame($sponsor->id, $received->counterparty_id);
        $this->assertSame('0xDIRECTHASH', $received->onchain_tx_hash);

        // Counter really did advance for both sponsor and upline.
        $this->assertSame(3, VaultSlotRetopupCounter::where('user_id', $sponsor->id)->where('slot_number', 1)->first()->retopup_count);
        $this->assertSame(1, VaultSlotRetopupCounter::where('user_id', $upline->id)->where('slot_number', 1)->first()->retopup_count);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
