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
 * previewPurchaseDestination() is a read-only peek used to let the buy-bot
 * frontend choose a fee-free direct wallet-to-wallet transfer instead of the
 * vault flow for plain-credit (Sponsor Income) AND retopup positions — see
 * VaultAutomationService::previewPurchaseDestination() and
 * StakeController::previewPurchaseType(). It must never mutate
 * VaultSlotRetopupCounter, and must agree exactly with what
 * creditPlainBusiness() / forwardRetopupDirect() would actually be called
 * for.
 */
class VaultAutomationServicePreviewPurchaseDestinationTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(string $tag, ?int $referralId): User
    {
        $user = new User();
        $user->username = 'test_'.$tag.'_'.uniqid();
        $user->referral_id = $referralId;
        $user->vault_address = 'vault_'.$tag;
        $user->save();

        return $user;
    }

    private function stake(User $user, float $paidAmount): void
    {
        $stake = new UserStaked();
        $stake->s_r_id = 0;
        $stake->member_id = $user->id;
        $stake->paid_amount = $paidAmount;
        $stake->save();
    }

    private function mockDependencies(int $activeDirects = 0): void
    {
        $vaultMock = Mockery::mock(PersonalVaultService::class);
        $vaultMock->shouldReceive('enabled')->andReturn(true);
        $vaultMock->shouldReceive('normalizeWallet')->andReturnUsing(fn ($u) => (string) $u);
        $this->app->instance(PersonalVaultService::class, $vaultMock);

        // Used by findEligibleRetopupUpline() when a retopup position's chain
        // gets walked (resolveRetopupChain()) — default to 0 so a chain with
        // no eligible upline falls straight to the company wallet, matching
        // the tests below that don't care about a real eligible upline.
        $roiMock = Mockery::mock(DirectRoiService::class);
        $roiMock->shouldReceive('countActiveDirects')->andReturn($activeDirects);
        $this->app->instance(DirectRoiService::class, $roiMock);
    }

    public function test_preview_matches_already_advanced_retopup_cadence_and_never_mutates_state(): void
    {
        $sponsor = $this->makeUser('sponsor', null);
        $user = $this->makeUser('user', $sponsor->id);
        $this->stake($user, 10); // Slot 1
        $this->stake($user, 20); // Slot 2 — already advanced past Slot 1

        $this->mockDependencies();
        $svc = app(VaultAutomationService::class);

        // No counter row yet — next purchase is position 1 -> plain.
        $preview = $svc->previewPurchaseDestination($user, 1);
        $this->assertSame('plain', $preview['type']);
        $this->assertSame($user->id, $preview['sponsor_id']);
        $this->assertDatabaseMissing('vault_slot_retopup_counters', ['user_id' => $user->id, 'slot_number' => 1]);

        // Seed the counter mid-cadence (retopup_count=2) — next (3rd) is a
        // retopup position. $sponsor has referral_id=null and 0 active
        // directs (mocked below), so findEligibleRetopupUpline() finds
        // nobody eligible and the chain falls straight to the company
        // wallet — previewPurchaseDestination() still reports this as a
        // payable 'plain' type (from the buyer's perspective it's the same
        // fee-free direct transfer either way), just pointed at that wallet
        // instead of $user's own.
        $counter = new VaultSlotRetopupCounter();
        $counter->user_id = $user->id;
        $counter->slot_number = 1;
        $counter->purchase_count = 0;
        $counter->retopup_count = 2;
        $counter->save();

        $retopupPreview = $svc->previewPurchaseDestination($user, 1);
        $this->assertSame('plain', $retopupPreview['type']);
        $this->assertSame($user->id, $retopupPreview['sponsor_id']); // original candidate, not the resolved recipient
        $this->assertSame((string) config('income.retopup_company_wallet'), $retopupPreview['wallet_address']);
        $this->assertDatabaseMissing('vault_slot_retopup_counters', ['user_id' => $sponsor->id, 'slot_number' => 1]);

        // Bump past the multiple of 3 — next (4th) should preview plain again.
        $counter->retopup_count = 3;
        $counter->save();
        $this->assertSame('plain', $svc->previewPurchaseDestination($user, 1)['type']);

        // Confirm the peek never wrote back to the counter row itself.
        $this->assertSame(3, VaultSlotRetopupCounter::where('user_id', $user->id)->where('slot_number', 1)->first()->retopup_count);
    }

    public function test_preview_resolves_retopup_to_the_real_eligible_upline_wallet(): void
    {
        $upline = $this->makeUser('upline', null); // has 3+ active directs -> eligible
        $sponsor = $this->makeUser('sponsor', $upline->id); // 0 active directs -> not eligible, skipped
        $user = $this->makeUser('user', $sponsor->id);
        $this->stake($user, 10); // Slot 1
        $this->stake($user, 20); // already advanced past Slot 1

        $vaultMock = Mockery::mock(PersonalVaultService::class);
        $vaultMock->shouldReceive('enabled')->andReturn(true);
        $vaultMock->shouldReceive('normalizeWallet')->andReturnUsing(fn ($u) => (string) $u);
        $this->app->instance(PersonalVaultService::class, $vaultMock);

        // $sponsor (the immediate referral_id) has too few active directs to
        // be eligible itself, so findEligibleRetopupUpline() must skip past
        // them to $upline.
        $roiMock = Mockery::mock(DirectRoiService::class);
        $roiMock->shouldReceive('countActiveDirects')->with($sponsor->id)->andReturn(0);
        $roiMock->shouldReceive('countActiveDirects')->with($upline->id)->andReturn(3);
        $this->app->instance(DirectRoiService::class, $roiMock);

        $counter = new VaultSlotRetopupCounter();
        $counter->user_id = $user->id;
        $counter->slot_number = 1;
        $counter->purchase_count = 0;
        $counter->retopup_count = 2; // next (3rd) is a retopup position
        $counter->save();

        $svc = app(VaultAutomationService::class);
        $preview = $svc->previewPurchaseDestination($user, 1);

        $this->assertSame('plain', $preview['type']);
        $this->assertSame($user->id, $preview['sponsor_id']);
        $this->assertSame($upline->username, $preview['wallet_address']);

        // Still just a peek — nobody's counter actually moved.
        $this->assertDatabaseMissing('vault_slot_retopup_counters', ['user_id' => $sponsor->id, 'slot_number' => 1]);
        $this->assertDatabaseMissing('vault_slot_retopup_counters', ['user_id' => $upline->id, 'slot_number' => 1]);
    }

    public function test_preview_is_unavailable_for_earmark_positions(): void
    {
        $sponsor = $this->makeUser('sponsor', null);
        $user = $this->makeUser('user', $sponsor->id);
        // Staked Slot 1 themselves (qualified to receive Slot-1 business) but
        // not yet advanced past it — still in the fresh earmark phase.
        $this->stake($user, 10);

        $this->mockDependencies();
        $svc = app(VaultAutomationService::class);

        // Position 1 (fresh, nothing purchased yet) previews plain.
        $this->assertSame('plain', $svc->previewPurchaseDestination($user, 1)['type']);

        // Seed purchase_count=1 — next purchase is position 2, which is an
        // earmark position, not a plain-credit one — must fall back to vault.
        $counter = new VaultSlotRetopupCounter();
        $counter->user_id = $user->id;
        $counter->slot_number = 1;
        $counter->purchase_count = 1;
        $counter->retopup_count = 0;
        $counter->save();

        $this->assertSame('unavailable', $svc->previewPurchaseDestination($user, 1)['type']);
    }

    public function test_preview_is_unavailable_when_nobody_in_the_chain_qualifies(): void
    {
        $sponsor = $this->makeUser('sponsor', null); // no stake — hasn't reached Slot 1 either

        $this->mockDependencies();
        $svc = app(VaultAutomationService::class);

        $preview = $svc->previewPurchaseDestination($sponsor, 1);
        $this->assertSame('unavailable', $preview['type']);
        $this->assertNull($preview['sponsor_id']);
        $this->assertNull($preview['wallet_address']);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
