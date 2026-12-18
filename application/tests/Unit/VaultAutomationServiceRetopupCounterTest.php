<?php

namespace Tests\Unit;

use App\Models\VaultSlotRetopupCounter;
use App\Services\Blockchain\VaultAutomationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use ReflectionClass;
use Tests\TestCase;

class VaultAutomationServiceRetopupCounterTest extends TestCase
{
    use DatabaseTransactions;

    private function callCounter(VaultAutomationService $svc, string $method, int $userId, int $slotNumber): int
    {
        $reflection = new ReflectionClass($svc);
        $m = $reflection->getMethod($method);
        $m->setAccessible(true);

        return $m->invoke($svc, $userId, $slotNumber);
    }

    public function test_retopup_counter_continues_the_running_count_from_where_earmark_left_off(): void
    {
        $svc = app(VaultAutomationService::class);
        $userId = 900001;
        $slot = 5;

        // Earmark phase: two directs bought before the slot advanced.
        $this->assertSame(1, $this->callCounter($svc, 'incrementSlotPositionCounter', $userId, $slot));
        $this->assertSame(2, $this->callCounter($svc, 'incrementSlotPositionCounter', $userId, $slot));

        // Slot advances early (e.g. a manual My Slots purchase) — the
        // retopup phase must continue the running count from 2 (seeded from
        // purchase_count), not restart at 1, so the very next direct (the
        // 3rd overall) is the one that hits the multiple-of-3 retopup.
        $this->assertSame(3, $this->callCounter($svc, 'incrementRetopupCounter', $userId, $slot));
        $this->assertSame(4, $this->callCounter($svc, 'incrementRetopupCounter', $userId, $slot));
        $this->assertSame(5, $this->callCounter($svc, 'incrementRetopupCounter', $userId, $slot));

        // Earmark counter itself is untouched by retopup-phase activity.
        $counter = VaultSlotRetopupCounter::where('user_id', $userId)->where('slot_number', $slot)->first();
        $this->assertSame(2, (int) $counter->purchase_count);
        $this->assertSame(5, (int) $counter->retopup_count);
    }

    public function test_retopup_counter_starts_at_1_when_there_was_no_earmark_phase(): void
    {
        $svc = app(VaultAutomationService::class);
        $userId = 900002;
        $slot = 5;

        // No earmark-phase activity at all (purchase_count stays 0) — the
        // retopup counter must still start cleanly at 1, not seed from 0.
        $this->assertSame(1, $this->callCounter($svc, 'incrementRetopupCounter', $userId, $slot));
        $this->assertSame(2, $this->callCounter($svc, 'incrementRetopupCounter', $userId, $slot));
        $this->assertSame(3, $this->callCounter($svc, 'incrementRetopupCounter', $userId, $slot));
    }
}
