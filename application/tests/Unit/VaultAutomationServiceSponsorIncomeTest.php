<?php

namespace Tests\Unit;

use App\Models\EarningWallet;
use App\Models\User;
use App\Models\UserStaked;
use App\Services\Blockchain\PersonalVaultService;
use App\Services\Blockchain\VaultAutomationService;
use App\Services\DirectRoiService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery;
use Tests\TestCase;

/**
 * Sponsor Income (replaced Daily/Level ROI) — flat, instant credit to the
 * sponsor's earning wallet on every position that is neither earmarked
 * toward the sponsor's own upgrade nor forwarded away as a retopup. Uses
 * the client's own confirmed worked example: a sponsor already on Slot 2
 * (so every Slot 1 purchase is retopup-phase from position 1) — directs
 * 1, 2, 4, 5 pay Sponsor Income; directs 3 and 6 are retopups instead.
 */
class VaultAutomationServiceSponsorIncomeTest extends TestCase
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

    public function test_sponsor_income_pays_only_non_earmark_non_retopup_positions(): void
    {
        $sponsor = $this->makeUser('sponsor', null);
        $user = $this->makeUser('user', $sponsor->id, 2); // already on Slot 2 — retopup-phase from the first Slot-1 direct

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
        $roiMock->shouldReceive('countActiveDirects')->andReturn(3); // sponsor qualifies — eligibility isn't what this test covers
        $this->app->instance(DirectRoiService::class, $roiMock);

        $svc = app(VaultAutomationService::class);

        $directs = [];
        for ($i = 1; $i <= 6; $i++) {
            $directs[$i] = $this->makeUser('direct'.$i, $user->id);
        }

        foreach ($directs as $direct) {
            $svc->handleDirectSlotPurchase($user, $direct, 1, 10.0);
        }

        // Directs 1, 2, 4, 5 pay Sponsor Income (earning_type 12) to $user.
        foreach ([1, 2, 4, 5] as $n) {
            $this->assertDatabaseHas('ewallet_logs', [
                'member_id' => $user->id,
                'earning_type' => 12,
                'amount' => 10,
            ]);
        }
        $this->assertSame(4, EarningWallet::where('member_id', $user->id)->where('earning_type', 12)->count(), 'Exactly 4 Sponsor Income rows — directs 1, 2, 4, 5');

        // Directs 3 and 6 are retopups, not Sponsor Income — no earning_type=12
        // row tied to those two counterparties.
        foreach ([3, 6] as $n) {
            $this->assertDatabaseMissing('ewallet_logs', [
                'member_id' => $user->id,
                'earning_type' => 12,
                'description' => 'Sponsor Income — Direct #'.$n.' Slot 1 purchase from '.obscureAddress($directs[$n]->username).' — normal vault credit',
            ]);
        }

        // Directs 3 and 6 trigger a retopup forward instead — landing on the
        // sponsor's own upline (the top-level $sponsor), not on the buying
        // direct (retopup_forward's counterparty is the receiving upline).
        $this->assertSame(
            2,
            \App\Models\VaultAutomationLog::where('user_id', $user->id)->where('event_type', 'retopup_forward')->count(),
            'Exactly 2 retopups fired — on directs 3 and 6'
        );
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
