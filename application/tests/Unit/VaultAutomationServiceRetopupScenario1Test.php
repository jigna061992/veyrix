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
 * Scenario 1 — A has only 1 direct, B. B's own 3rd/6th/9th direct
 * triggers B's retopup. Every hop, including the first, requires the
 * receiving upline to have >=3 active directs (MIN_ACTIVE_DIRECTS_FOR_RETOPUP).
 * A never satisfies that on its own 1 direct, so every one of B's retopups
 * skips A entirely and lands directly on the nearest eligible ancestor —
 * A never receives or counts any of it.
 */
class VaultAutomationServiceRetopupScenario1Test extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(string $tag, ?int $referralId = null): User
    {
        $user = new User();
        $user->username = 'test_'.$tag.'_'.uniqid();
        $user->referral_id = $referralId;
        $user->vault_address = 'vault_'.$tag;
        $user->current_slot = 1;
        $user->next_slot = 2;
        $user->save();

        return $user;
    }

    public function test_single_direct_sponsor_is_skipped_entirely_by_every_hop(): void
    {
        $top = $this->makeUser('top'); // eligible great-grandsponsor (>=3 directs)
        $a = $this->makeUser('a', $top->id); // only 1 direct (B) — never eligible
        $b = $this->makeUser('b', $a->id);

        $vaultMock = Mockery::mock(PersonalVaultService::class);
        $vaultMock->shouldReceive('normalizeWallet')->andReturnUsing(fn ($username) => (string) $username);
        $vaultMock->shouldReceive('ensureVaultDeployed')->andReturnUsing(fn ($wallet) => 'deployed_'.$wallet);
        $vaultMock->shouldReceive('autoUpgrade')->andReturn(['success' => true, 'txHash' => '0xFAKE']);
        $this->app->instance(PersonalVaultService::class, $vaultMock);

        $roiMock = Mockery::mock(DirectRoiService::class);
        // Only $top qualifies (>=3 directs) — A has just 1 direct (B) and never qualifies.
        $roiMock->shouldReceive('countActiveDirects')->andReturnUsing(
            fn ($userId) => $userId === $top->id ? 3 : 0
        );
        $this->app->instance(DirectRoiService::class, $roiMock);

        $svc = app(VaultAutomationService::class);
        $reflection = new ReflectionClass($svc);
        $forward = $reflection->getMethod('forwardRetopup');
        $forward->setAccessible(true);

        $slot = 1;
        // B's 3rd, 6th, 9th direct each independently trigger B's retopup.
        // Every one of these first hops skips A (ineligible) and lands
        // straight on $top.
        $forward->invoke($svc, $b, $b, $slot, 10.0, 3);
        $forward->invoke($svc, $b, $b, $slot, 10.0, 6);
        $forward->invoke($svc, $b, $b, $slot, 10.0, 9);

        $aCounter = VaultSlotRetopupCounter::where('user_id', $a->id)->where('slot_number', $slot)->first();
        $this->assertNull($aCounter, 'A must never receive or count any retopup — it is skipped at the first hop');
        $this->assertSame(0, VaultAutomationLog::where('user_id', $a->id)->where('event_type', 'retopup_received')->count());

        $forwardsFromB = VaultAutomationLog::where('user_id', $b->id)->where('event_type', 'retopup_forward')->get();
        $this->assertCount(3, $forwardsFromB);
        foreach ($forwardsFromB as $log) {
            $this->assertSame($top->id, $log->counterparty_id, 'Each of B\'s retopups must skip past ineligible A and land on the nearest eligible upline');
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
