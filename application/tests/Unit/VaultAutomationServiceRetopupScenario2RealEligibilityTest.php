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
 * Scenario 2, "all 3 directs working" — A has 3 real active/qualified
 * directs (B, C, D), each independently retopping on their own 3rd/6th/9th
 * direct. Uses the real DirectRoiService (no mocking of the eligibility
 * check) to prove two things end to end:
 *
 *  1. The diagram's exact sequence: G(B's 3rd)->B Retopup->A (payment #1),
 *     J(C's 3rd)->C Retopup->A (payment #2), M(D's 3rd)->D Retopup->A
 *     (payment #3) -> A's own retopup fires -> moves to A's Upline.
 *  2. The behavioral payoff of A actually being eligible (unlike the
 *     "3 directs, only 1 active" test): a retopup cascading from *below* A
 *     (e.g. B's own retopup going past its own first hop) now stops AT A
 *     instead of skipping past A to search further up — because A
 *     genuinely has >=3 active directs this time.
 */
class VaultAutomationServiceRetopupScenario2RealEligibilityTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(string $tag, ?int $referralId, bool $active): User
    {
        $user = new User();
        $user->username = 'test_'.$tag.'_'.uniqid();
        $user->referral_id = $referralId;
        $user->vault_address = 'vault_'.$tag;
        $user->current_slot = 1;
        $user->next_slot = 2;
        $user->activation_status = $active ? DirectRoiService::STATUS_ACTIVE : 'inactive';
        $user->activation_date = $active ? now() : null;
        $user->save();

        return $user;
    }

    public function test_three_active_directs_make_a_a_real_eligible_stop_point(): void
    {
        $top = $this->makeUser('top', null, true);
        $this->makeUser('topdirect1', $top->id, true);
        $this->makeUser('topdirect2', $top->id, true);

        // A's 3 directs — all active this time.
        $a = $this->makeUser('a', $top->id, true);
        $b = $this->makeUser('b', $a->id, true);
        $c = $this->makeUser('c', $a->id, true);
        $d = $this->makeUser('d', $a->id, true);

        $roiService = app(DirectRoiService::class);
        $this->assertSame(3, $roiService->countActiveDirects((int) $a->id), 'A really has 3 active directs this time');
        $this->assertSame(3, $roiService->countActiveDirects((int) $top->id));

        $vaultMock = Mockery::mock(PersonalVaultService::class);
        $vaultMock->shouldReceive('normalizeWallet')->andReturnUsing(fn ($username) => (string) $username);
        $vaultMock->shouldReceive('ensureVaultDeployed')->andReturnUsing(fn ($wallet) => 'deployed_'.$wallet);
        $vaultMock->shouldReceive('autoUpgrade')->andReturn(['success' => true, 'txHash' => '0xFAKE']);
        $this->app->instance(PersonalVaultService::class, $vaultMock);

        // DirectRoiService intentionally NOT mocked — real eligibility check.
        $svc = app(VaultAutomationService::class);
        $reflection = new ReflectionClass($svc);
        $forward = $reflection->getMethod('forwardRetopup');
        $forward->setAccessible(true);

        $slot = 1;

        // --- Part 1: reproduce the diagram exactly ---
        // G (B's 3rd) -> B Retopup -> A -> A's Payment #1
        $forward->invoke($svc, $b, $b, $slot, 10.0, 3, 0);
        // J (C's 3rd) -> C Retopup -> A -> A's Payment #2
        $forward->invoke($svc, $c, $c, $slot, 10.0, 3, 0);
        // M (D's 3rd) -> D Retopup -> A -> A's Payment #3 -> A Retopup -> A's Upline
        $forward->invoke($svc, $d, $d, $slot, 10.0, 3, 0);

        $aCounter = VaultSlotRetopupCounter::where('user_id', $a->id)->where('slot_number', $slot)->first();
        $this->assertSame(3, (int) $aCounter->retopup_count, 'A\'s payments counted 1, 2, 3 from B, C, D independently');

        $this->assertSame(3, VaultAutomationLog::where('user_id', $a->id)->where('event_type', 'retopup_received')->count());

        $forwardFromA = VaultAutomationLog::where('user_id', $a->id)->where('event_type', 'retopup_forward')->first();
        $this->assertNotNull($forwardFromA, 'A\'s own retopup should fire on the 3rd payment');
        $this->assertSame($top->id, $forwardFromA->counterparty_id, 'A\'s retopup moves up to A\'s Upline, same as before — A being eligible does not make it stop at A itself');

        $topCounter = VaultSlotRetopupCounter::where('user_id', $top->id)->where('slot_number', $slot)->first();
        $this->assertSame(1, (int) $topCounter->retopup_count);

        // --- Part 2: the payoff of real eligibility — a cascade from BELOW
        // A (depth=1, simulating B's own downline pushing B's own count to a
        // multiple of 3) must land AT A instead of skipping past it like the
        // "only 1 active direct" test proved it would — because A genuinely
        // has >=3 active directs this time. Every hop uses the same
        // eligible-upline search, so this behaves the same at depth=0 too.
        $forward->invoke($svc, $b, $b, $slot, 10.0, 3, 1);

        $forwardFromB = VaultAutomationLog::where('user_id', $b->id)->where('event_type', 'retopup_forward')->latest('id')->first();
        $this->assertNotNull($forwardFromB);
        $this->assertSame($a->id, $forwardFromB->counterparty_id, 'With 3 real active directs, A is now a genuine eligible stop point — B\'s deeper cascade lands on A, not skipping past to top');
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
