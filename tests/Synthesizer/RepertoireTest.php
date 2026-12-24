<?php

namespace Tests\Synthesizer;

use App\DevSeed\Repertoire;
use App\DevSeed\Simulator;
use PHPUnit\Framework\TestCase;

/**
 * The "What can happen in a run" list on the Generate data page (App\DevSeed\Repertoire), added
 * in December 2026: its chances come from the generator's settings, and actions that kOS does not
 * record are marked.
 *
 * Why: developers use the list to know what to look for in the database and where the gaps are.
 * A chance that did not follow the settings would mislead them, and an unmarked memory-only action
 * would send them looking for data that does not exist.
 */
final class RepertoireTest extends TestCase
{
    private function settings(): array
    {
        return Simulator::settings(__DIR__.'/../../database/seeders/data');
    }

    private function item(array $groups, string $what): array
    {
        foreach ($groups as $group) {
            foreach ($group['items'] as $item) {
                if (str_starts_with($item['what'], $what)) {
                    return $item;
                }
            }
        }
        $this->fail("No item starting \"$what\".");
    }

    /**
     * Chances are worked out from the settings, the calibrated values included, and follow them
     * when they change.
     *
     * Why: the list must describe the generator as it is set up, not as it once was.
     */
    public function test_chances_follow_the_settings(): void
    {
        $s = $this->settings();
        $s['simulation']['training_chance_per_hour'] = 0.25;
        $s['simulation']['team_join_per_visit'] = 0.01;

        $groups = Repertoire::groups($s);

        $this->assertStringStartsWith('25% each hour', $this->item($groups, 'A trainer trains')['chance']);
        $this->assertStringStartsWith('1% of visits', $this->item($groups, 'A member joins a team')['chance']);
    }

    /**
     * Leaving the building, coming in behind someone after forgetting a fob, walking in through
     * the open Front Door, and the board's approval are marked as not recorded; swipes, statuses
     * and authorizations are not.
     *
     * Why: kOS keeps nothing for the first four (no swipe out, no swipe, no approval record).
     */
    public function test_memory_only_actions_are_marked(): void
    {
        $groups = Repertoire::groups($this->settings());

        foreach (['A member leaves', 'A member forgets their key fob', 'On a Tuesday evening, a member walks in', 'The board approves', 'An active member comes in'] as $what) {
            $this->assertTrue($this->item($groups, $what)['memory'], $what);
        }
        foreach (['A member arrives through a door', 'A trainer trains', 'A member goes on hiatus', 'The board declines'] as $what) {
            $this->assertFalse($this->item($groups, $what)['memory'], $what);
        }
    }

    /**
     * Every goal is listed, marked as not recorded, with its weight and who it is open to; planned
     * and group trainings follow their settings.
     *
     * Why: developers adjust the goal weights and the training settings from what this card shows.
     */
    public function test_goals_and_planned_trainings_are_listed(): void
    {
        $s = $this->settings();
        $s['simulation']['goals']['woodshop']['weight'] = 7;
        $s['simulation']['group_training']['3D printers']['from_active_members'] = 123;

        $groups = Repertoire::groups($s);

        $wood = $this->item($groups, 'Work on a project in the wood shop');
        $this->assertTrue($wood['memory']);
        $this->assertStringStartsWith('Weight 7,', $wood['chance']);
        $this->assertStringContainsString('members trained on the Wood Shop - Table Saw', $wood['chance']);
        $this->assertStringContainsString('A second visit 1 day after 60% of visits to start a long 3D print', $this->item($groups, 'Collect their 3D print')['chance']);
        $this->assertStringContainsString('once there are 123 active members', $this->item($groups, 'Group training on the 3D printers')['chance']);
        $this->assertFalse($this->item($groups, 'A member asks on Slack to be trained')['memory'], 'it writes an authorization');
        $this->assertStringStartsWith('The first Thu of every month, 19:00 to 22:00', $this->item($groups, 'The board meeting')['chance']);
    }

    /**
     * Percentages are shown to two significant figures, so small nightly chances stay readable.
     *
     * Why: many chances are a fraction of a percent a night.
     */
    public function test_percentages_have_two_significant_figures(): void
    {
        $this->assertSame('14%', Repertoire::pct(0.13918));
        $this->assertSame('6.5%', Repertoire::pct(0.0645));
        $this->assertSame('0.065%', Repertoire::pct(0.000645));
        $this->assertSame('0.4%', Repertoire::pct(0.004));
        $this->assertSame('30%', Repertoire::pct(0.298));
        $this->assertSame('80%', Repertoire::pct(0.80));
        $this->assertSame('100%', Repertoire::pct(1));
        $this->assertSame('0%', Repertoire::pct(0));
    }
}
