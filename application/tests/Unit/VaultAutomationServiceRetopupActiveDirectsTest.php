<?php

namespace Tests\Unit;

use App\Models\User;
use App\Models\VaultAutomationLog;
use App\Models\VaultSlotRetopupCounter;
use App\Services\Blockchain\PersonalVaultService;
use App\Services\Blockchain\VaultAutomationService;
use App\Services\DirectRoiService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery;
use ReflectionClass;
use Tests\TestCase;

/**
 * "A has 3 directs, but only 1 works" — retopup eligibility must be based
 * on the REAL DirectRoiService::countActiveDirects() (only requires the
 * direct's own account to be active — no recency window, no requirement
 * that they've built a downline), not raw referral_id headcount. A with 3
 * directs where only 1 is actually active must behave exactly like
 * Scenario 1 (not eligible, cascade skips A), even though A technically has
 * 3 people under them. Uses the real DirectRoiService — no mocking of the
 * eligibility check itself — only the blockchain calls are faked.
 */
class VaultAutomationServiceRetopupActiveDirectsTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(string $tag, ?int $referralId = null, bool $active = false, ?\Illuminate\Support\Carbon $activationDate = null): User
    {
        $user = new User();
        $user->username = 'test_'.$tag.'_'.uniqid();
        $user->referral_id = $referralId;
        $user->vault_address = 'vault_'.$tag;
        $user->current_slot = 1;
        $user->next_slot = 2;
        $user->activation_status = $active ? DirectRoiService::STATUS_ACTIVE : 'inactive';
        $user->activation_date = $active ? ($activationDate ?? now()) : null;
        $user->save();

        return $user;
    }

    public function test_direct_active_outside_the_100_day_window_still_counts(): void
    {
        $top = $this->makeUser('top2', null, true);
        $this->makeUser('topdirect1', $top->id, true);
        $this->makeUser('topdirect2', $top->id, true);

        $a = $this->makeUser('a2', $top->id, true);
        // All 3 of A's directs are active, but activated 300 days ago — well
        // outside Direct ROI %'s 100-day contribution_window_days. Retopup
        // eligibility must NOT care about that window at all.
        $longAgo = now()->subDays(300);
        $b = $this->makeUser('b2', $a->id, true, $longAgo);
        $this->makeUser('c2', $a->id, true, $longAgo);
        $this->makeUser('d2', $a->id, true, $longAgo);

        $roiService = app(DirectRoiService::class);
        // The OLD windowed method would report 0 for A here — proving the two methods diverge.
        $this->assertSame(0, $roiService->countQualifiedActiveDirects((int) $a->id), 'sanity: the windowed Direct ROI % method excludes them');
        $this->assertSame(3, $roiService->countActiveDirects((int) $a->id), 'retopup eligibility ignores the activation-recency window entirely');

        $vaultMock = Mockery::mock(PersonalVaultService::class);
        $vaultMock->shouldReceive('normalizeWallet')->andReturnUsing(fn ($username) => (string) $username);
        $vaultMock->shouldReceive('ensureVaultDeployed')->andReturnUsing(fn ($wallet) => 'deployed_'.$wallet);
        $vaultMock->shouldReceive('autoUpgrade')->andReturn(['success' => true, 'txHash' => '0xFAKE']);
        $this->app->instance(PersonalVaultService::class, $vaultMock);

        $svc = app(VaultAutomationService::class);
        $reflection = new ReflectionClass($svc);
        $forward = $reflection->getMethod('forwardRetopup');
        $forward->setAccessible(true);

        // Every hop (first hop included) goes through the eligible-upline
        // search — depth only bounds recursion, so depth=1 here behaves the
        // same as depth=0 would.
        $forward->invoke($svc, $b, $b, 1, 10.0, 3, 1);

        $forwardFromB = VaultAutomationLog::where('user_id', $b->id)->where('event_type', 'retopup_forward')->first();
        $this->assertNotNull($forwardFromB);
        $this->assertSame($a->id, $forwardFromB->counterparty_id, 'A must be treated as eligible despite its directs activating 300 days ago');
    }

    public function test_three_directs_but_only_one_active_behaves_like_scenario_1(): void
    {
        $top = $this->makeUser('top', null, true);
        // $top needs >=3 of ITS OWN active directs to be eligible — give it 2
        // unrelated active children plus $a itself (also active) below, for 3 total.
        $this->makeUser('topdirect1', $top->id, true);
        $this->makeUser('topdirect2', $top->id, true);

        $a = $this->makeUser('a', $top->id, true);
        // A has 3 directs total (b, c, d), but only B is active/qualified.
        $b = $this->makeUser('b', $a->id, true);
        $this->makeUser('c', $a->id, false);
        $this->makeUser('d', $a->id, false);

        // Sanity check: real service must report 1 active direct for A, not 3.
        $roiService = app(DirectRoiService::class);
        $this->assertSame(1, $roiService->countActiveDirects((int) $a->id), 'A has 3 referrals but only 1 active direct');
        $this->assertSame(3, $roiService->countActiveDirects((int) $top->id), 'top has 3 active directs and should be eligible');

        $vaultMock = Mockery::mock(PersonalVaultService::class);
        $vaultMock->shouldReceive('normalizeWallet')->andReturnUsing(fn ($username) => (string) $username);
        $vaultMock->shouldReceive('ensureVaultDeployed')->andReturnUsing(fn ($wallet) => 'deployed_'.$wallet);
        $vaultMock->shouldReceive('autoUpgrade')->andReturn(['success' => true, 'txHash' => '0xFAKE']);
        $this->app->instance(PersonalVaultService::class, $vaultMock);

        // DirectRoiService intentionally NOT mocked here — this is the point of the test.
        $svc = app(VaultAutomationService::class);
        $reflection = new ReflectionClass($svc);
        $forward = $reflection->getMethod('forwardRetopup');
        $forward->setAccessible(true);

        $slot = 1;
        // B's (A's only active direct) 3rd, 6th, 9th direct each trigger B's
        // retopup. Real eligibility (A has 1 active direct, not 3) must skip
        // A on every hop, including the first — landing straight on $top.
        $forward->invoke($svc, $b, $b, $slot, 10.0, 3);
        $forward->invoke($svc, $b, $b, $slot, 10.0, 6);
        $forward->invoke($svc, $b, $b, $slot, 10.0, 9);

        $aCounter = VaultSlotRetopupCounter::where('user_id', $a->id)->where('slot_number', $slot)->first();
        $this->assertNull($aCounter, 'A (3 directs, only 1 active) must never receive or count any retopup — it is skipped at the first hop');

        $forwardsFromB = VaultAutomationLog::where('user_id', $b->id)->where('event_type', 'retopup_forward')->get();
        $this->assertCount(3, $forwardsFromB);
        foreach ($forwardsFromB as $log) {
            $this->assertSame($top->id, $log->counterparty_id, 'Every one of B\'s retopups must skip ineligible A and land on the nearest eligible upline');
        }

        $topCounter = VaultSlotRetopupCounter::where('user_id', $top->id)->where('slot_number', $slot)->first();
        $this->assertSame(3, (int) $topCounter->retopup_count, 'Top receives and counts all 3 of B\'s retopups directly');
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
