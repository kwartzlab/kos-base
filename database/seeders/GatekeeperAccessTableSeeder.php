<?php

namespace Database\Seeders;

use App\Models\Authentication;
use App\Models\Authorization;
use App\Models\Gatekeeper;
use App\Models\TeamAssignment;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Database\Seeder;

/**
 * Gives each tool some authorized members and a trainer, and gives two tools swipe history.
 *
 * The other tools have no swipes on purpose: a gatekeeper can only be deleted without history.
 */
class GatekeeperAccessTableSeeder extends Seeder
{
    private array $tools_with_history = ['Laser Cutter', 'Table Saw'];

    public function run(): void
    {
        $trainer = User::query()->where('email', 'bod-dev@kwartzlab.ca')->firstOrFail();
        $members = User::query()
            ->where('status', UserStatus::STATUS_ACTIVE)
            ->whereDoesntHave('roles')
            ->orderBy('id')
            ->limit(5)
            ->get();

        foreach (Gatekeeper::query()->where('type', 'lockout')->get() as $tool) {
            TeamAssignment::query()->create([
                'user_id' => $trainer->id,
                'gatekeeper_id' => $tool->id,
                'team_role' => 'trainer',
                'status' => 'active',
            ]);

            foreach ($members as $index => $member) {
                Authorization::query()->create(['user_id' => $member->id, 'gatekeeper_id' => $tool->id]);

                if (in_array($tool->name, $this->tools_with_history)) {
                    $this->createSwipe($tool, $member, $index + 1);
                }
            }
        }
    }

    // one hour of use, the given number of days ago
    private function createSwipe(Gatekeeper $tool, User $member, int $daysAgo): void
    {
        $key = $member->keys()->firstOrFail();

        Authentication::query()->create([
            'gatekeeper_id' => $tool->id,
            'user_id' => $member->id,
            'key_id' => $key->id,
            'rfid' => $key->rfid,
            'result' => 'allow',
            'lock_in' => now()->subDays($daysAgo),
            'lock_out' => now()->subDays($daysAgo)->addHour(),
        ]);
    }
}
