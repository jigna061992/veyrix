<?php

namespace Tests\Unit;

use App\Models\User;
use App\Models\UserStaked;
use App\Models\VaultSlotRetopupCounter;
use App\Services\Blockchain\PersonalVaultService;
use App\Services\Blockchain\VaultAutomationService;
use App\Services\DirectRoiService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery;
use Tests\TestCase;

/**
 * Reproduces the exact production case the client reported for Slot 1 ($10):
 * sponsor 0xc113...79a9 (1 direct) <- 0x2278...788d, whose 1st real direct
 * (0x37ad...d733) landed during the earmark phase (purchase_count -> 1), then
 * 0x2278...788d manually bought Slot 2 via My Slots before a 2nd earmark
 * direct arrived — ending the earmark phase one direct short of what would
 * naturally have completed it. Under the pre-fix code, the retopup-phase
 * counter restarted at 1, so retopup fired on the 4th real direct
 * (0xf593...ad8c) instead of the 3rd. This test proves the fix: the retopup
 * counter now continues from where the earmark phase left off, so the very
 * next 3rd real direct fires it instead.
 *
 * The sponsor's own eligibility (>=3 active directs, required on every hop
 * including this first one) is a separate concern covered by the Scenario 1
 * / ActiveDirects tests — mocked here to always qualify so this test stays
 * focused on the counter-continuity fix.
 */
class VaultAutomationServiceRealWorldTransitionTest extends TestCase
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

    public function test_retopup_fires_on_the_3rd_real_direct_after_a_manual_early_slot_upgrade(): void
    {
        $sponsor = $this->makeUser('sponsor_0xc113', null); // stand-in for 0xc113...79a9
        $user = $this->makeUser('user_0x2278', $sponsor->id); // stand-in for 0x2278...788d

        // Real production history: the 1st direct (0x37ad...d733) bought
        // Slot 1 during the earmark phase -> purchase_count = 1.
        VaultSlotRetopupCounter::create([
            'user_id' => $user->id, 'slot_number' => 1, 'purchase_count' => 1, 'retopup_count' => 0,
        ]);
        // Then the user manually bought Slot 1 and Slot 2 via My Slots
        // (real staked_requests #197/#206) -> current_slot resolves to 2.
        $stake1 = new UserStaked();
        $stake1->s_r_id = 0;
        $stake1->member_id = $user->id;
        $stake1->paid_amount = 10;
        $stake1->save();

        $stake2 = new UserStaked();
        $stake2->s_r_id = 0;
        $stake2->member_id = $user->id;
        $stake2->paid_amount = 20;
        $stake2->save();

        $vaultMock = Mockery::mock(PersonalVaultService::class);
        $vaultMock->shouldReceive('enabled')->andReturn(true);
        $vaultMock->shouldReceive('normalizeWallet')->andReturnUsing(fn ($u) => (string) $u);
        $vaultMock->shouldReceive('reconcileDeployedVault')->andReturnNull();
        $vaultMock->shouldReceive('ensureVaultDeployed')->andReturnUsing(fn ($w) => 'deployed_'.$w);
        $vaultMock->shouldReceive('autoUpgrade')->andReturn(['success' => true, 'txHash' => '0xFAKE']);
        $this->app->instance(PersonalVaultService::class, $vaultMock);

        $roiMock = Mockery::mock(DirectRoiService::class);
        $roiMock->shouldReceive('countActiveDirects')->andReturn(3); // sponsor qualifies — not what this test is about
        $this->app->instance(DirectRoiService::class, $roiMock);

        $svc = app(VaultAutomationService::class);

        // Stand-ins for the 2nd and 3rd real directs (0x68d6...0db0 and
        // 0x2c2e...a241 in production) — the 3rd is the one that should now
        // trigger the retopup, one direct earlier than the pre-fix behavior.
        $direct2 = $this->makeUser('direct2', $user->id);
        $direct3 = $this->makeUser('direct3', $user->id);

        $svc->handleDirectSlotPurchase($user, $direct2, 1, 10.0);
        $svc->handleDirectSlotPurchase($user, $direct3, 1, 10.0);

        $counter = VaultSlotRetopupCounter::where('user_id', $user->id)->where('slot_number', 1)->first();
        $this->assertSame(3, (int) $counter->retopup_count, 'Running count continues 1 (earmark) -> 2 -> 3, landing the 3rd real direct on the retopup trigger');

        $this->assertDatabaseHas('vault_automation_logs', [
            'user_id' => $user->id,
            'event_type' => 'plain_credit',
            'counterparty_id' => $direct2->id,
        ]);

        $this->assertDatabaseHas('vault_automation_logs', [
            'user_id' => $user->id,
            'event_type' => 'retopup_forward',
            'counterparty_id' => $sponsor->id,
        ]);

    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
