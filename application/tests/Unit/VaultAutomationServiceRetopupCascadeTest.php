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
 * Scenario 2 — a sponsor with 3+ direct downlines, each independently
 * retopping on their own 3rd/6th/9th direct: every landed retopup counts as
 * one of the receiving sponsor's own retopup-phase payments, and once that
 * sponsor's own count also hits a multiple of 3, it cascades on up the chain.
 */
class VaultAutomationServiceRetopupCascadeTest extends TestCase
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

    public function test_three_independent_downline_retopups_cascade_once_to_the_shared_sponsor(): void
    {
        $e = $this->makeUser('e'); // top of chain
        $a = $this->makeUser('a', $e->id); // shared sponsor of B, C, D
        $b = $this->makeUser('b', $a->id);
        $c = $this->makeUser('c', $a->id);
        $d = $this->makeUser('d', $a->id);

        $vaultMock = Mockery::mock(PersonalVaultService::class);
        $vaultMock->shouldReceive('normalizeWallet')->andReturnUsing(fn ($username) => (string) $username);
        $vaultMock->shouldReceive('ensureVaultDeployed')->andReturnUsing(fn ($wallet) => 'deployed_'.$wallet);
        $vaultMock->shouldReceive('autoUpgrade')->andReturn(['success' => true, 'txHash' => '0xFAKE']);
        $this->app->instance(PersonalVaultService::class, $vaultMock);

        $roiMock = Mockery::mock(DirectRoiService::class);
        $roiMock->shouldReceive('countActiveDirects')->andReturnUsing(
            fn ($userId) => in_array($userId, [$a->id, $e->id], true) ? 3 : 0
        );
        $this->app->instance(DirectRoiService::class, $roiMock);

        $svc = app(VaultAutomationService::class);
        $reflection = new ReflectionClass($svc);
        $forward = $reflection->getMethod('forwardRetopup');
        $forward->setAccessible(true);

        $slot = 1;
        // B's, C's, and D's own 3rd-direct retopup events, independently, all land on A.
        $forward->invoke($svc, $b, $b, $slot, 10.0, 3);
        $forward->invoke($svc, $c, $c, $slot, 10.0, 3);
        $forward->invoke($svc, $d, $d, $slot, 10.0, 3);

        $aCounter = VaultSlotRetopupCounter::where('user_id', $a->id)->where('slot_number', $slot)->first();
        $eCounter = VaultSlotRetopupCounter::where('user_id', $e->id)->where('slot_number', $slot)->first();

        $this->assertSame(3, (int) $aCounter->retopup_count, 'A should have received 3 payments (from B, C, D)');
        $this->assertSame(1, (int) $eCounter->retopup_count, 'A\'s 3rd payment should cascade one payment up to E');

        $this->assertSame(3, VaultAutomationLog::where('user_id', $a->id)->where('event_type', 'retopup_received')->count());
        $this->assertSame(1, VaultAutomationLog::where('user_id', $a->id)->where('event_type', 'retopup_forward')->count(), 'A\'s own retopup should fire exactly once, on the 3rd receipt');
        $this->assertSame(1, VaultAutomationLog::where('user_id', $e->id)->where('event_type', 'retopup_received')->count());
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
