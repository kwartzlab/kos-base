<?php

namespace Tests\Unit\Charts;

use App\Charts\LabActivityChart;
use App\Models\Gatekeeper;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The "Visiting Members" chart on the dashboard counts, for each day of the last month, how many
 * different members came in through any of the lab's doors.
 *
 * It used to count only gatekeeper 11, hardcoded in config/kwartzlabos.php as the one entrance.
 * The lab has four doors and any of them can be an entrance, and gatekeeper 11 is a different
 * gatekeeper (or none) on any other install, such as a development database. The chart now finds
 * the doors by their type. Added with the development seed work (November 2026).
 */
final class LabActivityChartTest extends TestCase
{
    use RefreshDatabase;

    // Records a swipe by a member at a gatekeeper on a given day.
    private function swipe(User $user, Gatekeeper $gatekeeper, Carbon $at): void
    {
        DB::table('authentications')->insert([
            'user_id' => $user->id, 'gatekeeper_id' => $gatekeeper->id, 'rfid' => 'fob-'.$user->id,
            'result' => 'granted', 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    /**
     * Two members come in yesterday: one through each of two doors, and the first comes in again
     * through the second door. A third member only uses a tool. The chart shows 2 for yesterday.
     *
     * Why: visits through every door must count, each member once a day however many doors they
     * use, and tool use must not count as a visit. None of this may depend on gatekeeper ids.
     */
    public function test_it_counts_each_member_once_a_day_at_any_door_but_not_at_tools(): void
    {
        Carbon::setTestNow('2026-11-20 12:00:00');
        $mainDoor = Gatekeeper::factory()->create(['name' => 'Members Entrance', 'type' => 'doorway']);
        $sideDoor = Gatekeeper::factory()->create(['name' => 'Side Door', 'type' => 'doorway']);
        $tool = Gatekeeper::factory()->create(['name' => 'Table Saw', 'type' => 'lockout']);
        [$first, $second, $toolUser] = User::factory()->count(3)->active()->create()->all();

        $yesterday = Carbon::parse('2026-11-19 19:00:00');
        $this->swipe($first, $mainDoor, $yesterday);
        $this->swipe($first, $sideDoor, $yesterday->copy()->addHour());
        $this->swipe($second, $sideDoor, $yesterday);
        $this->swipe($toolUser, $tool, $yesterday);

        $chart = new LabActivityChart;
        $values = $chart->datasets[0]->values;

        $this->assertSame(2, $values[count($values) - 2], 'yesterday');
        $this->assertSame(2, array_sum($values), 'no other day has visits');
        Carbon::setTestNow();
    }
}
