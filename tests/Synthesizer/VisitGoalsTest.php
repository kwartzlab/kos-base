<?php

namespace Tests\Synthesizer;

use App\DevSeed\NullWriter;
use App\DevSeed\Simulator;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Goals, planned trainings, group trainings and gatherings in the generator (App\DevSeed\Simulator),
 * added in December 2026. Runs the simulation in memory from the base seed's founders (no
 * database) and reads its log.
 *
 * Why: these shape most of the generated swipes and authorizations. A planned training must look
 * like one in the data (the trainer starts the tool, then the member is authorized and tests
 * their fob, with both in the building), and the log must say what kOS does not record, so
 * developers do not look for it.
 */
final class VisitGoalsTest extends TestCase
{
    private const DATA = __DIR__.'/../../database/seeders/data';

    /** Runs the first days of the history with the given simulation settings and returns the log. */
    private function simulate(array $simulation, string $until): array
    {
        $lines = [];
        $founders = count(require self::DATA.'/founders.php');
        $sim = new Simulator(new NullWriter($founders + 1), self::DATA, function ($line) use (&$lines) {
            $lines[] = $line;
        });
        $sim->override($simulation);
        $sim->loadBaseFiles();
        $tz = $sim->setting('lab.timezone');
        $sim->run(CarbonImmutable::parse('2018-01-01 00:00', $tz)->utc(), CarbonImmutable::parse($until.' 00:00', $tz)->utc(), 20180101);

        return $lines;
    }

    /**
     * Every arrival names the visit's goal, and no log line says what is or is not recorded.
     *
     * Why: the log tells what happens; the "What can happen in a run" card alone says what kOS
     * records, so the two cannot disagree.
     */
    public function test_every_arrival_has_a_goal_and_the_log_says_nothing_about_recording(): void
    {
        $lines = $this->simulate([], '2018-01-08');
        $arrivals = preg_grep('/ (arrives|comes in with another member) /', $lines);

        $this->assertNotEmpty($arrivals);
        foreach ($arrivals as $line) {
            $this->assertMatchesRegularExpression('/ to [a-z].+$/', $line);
        }
        $this->assertEmpty(preg_grep('/not recorded|is recorded/', $lines));
    }

    /**
     * A planned training: the member asks on Slack (not recorded), and on the planned day the
     * trainer and the member arrive within 30 minutes of each other, and after at least 30
     * minutes the trainer authorizes the member. With every training planned, none happen on the
     * spot.
     *
     * Why: this is how most training happens at the lab, and the authorization must come from a
     * trainer who is in the building with the member.
     */
    public function test_a_planned_training_brings_both_in_and_ends_in_an_authorization(): void
    {
        $lines = $this->simulate(['training_chance_per_hour' => 0.3, 'planned_training' => ['share' => 1] + $this->plannedSettings()], '2018-01-22');

        $this->assertEmpty(preg_grep('/on the spot/', $lines));
        $this->assertNotEmpty(preg_grep('/ asks on Slack to be trained on the .+; a trainer volunteers for \d{4}-\d\d-\d\d$/', $lines));
        $planned = preg_grep('/Planned training: (.+) meets (.+) to train them on the (.+) \(arranged on Slack\)$/', $lines);
        $this->assertNotEmpty($planned);
        foreach ($planned as $line) {
            preg_match('/^(\S+ \S+)  Planned training: (.+) meets (.+) to train them on the (.+) \(/', $line, $m);
            [, $at, $trainer, $member, $tool] = $m;
            $date = substr($at, 0, 10);
            $trainerIn = $this->timeOf($lines, "/^$date .*  ".preg_quote($trainer, '/').' arrives .* to teach a planned training/');
            $memberIn = $this->timeOf($lines, "/^$date .*  ".preg_quote($member, '/').' (arrives|comes in) .* to get trained on the '.preg_quote($tool, '/').'/');
            $authorized = $this->timeOf($lines, "/^$date .*  ".preg_quote("$trainer authorizes $member on the $tool", '/').'$/');
            $this->assertNotNull($trainerIn, $line);
            $this->assertNotNull($memberIn, $line);
            $this->assertLessThanOrEqual(30 * 60, abs($trainerIn - $memberIn), $line);
            $this->assertNotNull($authorized, $line);
            $this->assertGreaterThanOrEqual(strtotime($at) + 30 * 60, $authorized, $line);
        }
    }

    /**
     * The weekly printer group training: on Thursdays, once the lab is big enough, a trainer
     * authorizes a group. On the first Thursday, a trainer at the board meeting does not lead it.
     * (The group is checked on the second Thursday: in the first weeks every printer trainer may
     * be at the board meeting, and then there is no group that week.)
     *
     * Why: the 3D printers' training comes in weekly groups at the real lab, and a trainer who is
     * at the board meeting leaves the group to another trainer.
     */
    public function test_the_printer_group_training_authorizes_a_group(): void
    {
        $groups = ['3D printers' => ['tools' => ['3D printers Bambu P1S'], 'weekday' => 'Thu', 'at' => '19:00',
            'size' => [4, 4], 'from_active_members' => 0, 'minutes' => 60]];
        $lines = $this->simulate(['group_training' => $groups, 'training_chance_per_hour' => 0], '2018-01-19');

        $group = array_values(preg_grep('/^2018-01-11 .*Group training on the 3D printers: (.+) trains (.+)$/', $lines));
        $this->assertCount(1, $group);
        preg_match('/: (.+) trains (.+)$/', $group[0], $m);
        $trainees = preg_split('/, | and /', $m[2]);
        $this->assertGreaterThanOrEqual(1, count($trainees));
        foreach ($trainees as $name) {
            $this->assertNotEmpty(preg_grep('/^2018-01-11 .*'.preg_quote("{$m[1]} authorizes $name on the 3D printers Bambu P1S", '/').'$/', $lines), $name);
        }
        foreach (preg_grep('/  Group training/', $lines) as $line) {
            $this->assertSame('Thu', date('D', strtotime(substr($line, 0, 10))), 'only on Thursdays: '.$line);
            preg_match('/: (.+) trains /', $line, $m);
            $this->assertEmpty(preg_grep('/^'.substr($line, 0, 10).' .*  '.preg_quote($m[1], '/').' arrives .* to come to the board meeting/', $lines), $line);
        }
    }

    /**
     * Kiln firings: every other Friday a member trained on the kiln comes in in the evening to
     * load it and starts the firing at about 8 pm; two days later a different member unloads it.
     *
     * Why: the kiln is fired every other week, timed for cheaper electricity, and loading and
     * unloading are done by different members of the small group who use it.
     */
    public function test_the_kiln_is_loaded_every_other_friday_and_unloaded_by_someone_else(): void
    {
        $lines = $this->simulate([], '2018-02-20');

        $loads = array_values(preg_grep('/  (.+) arrives .* to load the kiln for a firing$/', $lines));
        $this->assertSame(['2018-01-05', '2018-01-19', '2018-02-02', '2018-02-16'], array_map(fn ($l) => substr($l, 0, 10), $loads));
        foreach ($loads as $line) {
            $date = substr($line, 0, 10);
            preg_match('/  (.+) arrives /', $line, $m);
            $fire = $this->timeOf($lines, '/^'.$date.' .*  '.preg_quote($m[1], '/').' starts a kiln firing of about 36 hours/');
            $this->assertNotNull($fire, $line);
            $this->assertEqualsWithDelta(strtotime("$date 20:00"), $fire, 10 * 60, $line);
            $sunday = date('Y-m-d', strtotime("$date +2 days"));
            $unload = array_values(preg_grep('/^'.$sunday.' .*  (.+) arrives .* to unload the kiln after a firing$/', $lines));
            $this->assertCount(1, $unload, $line);
            $this->assertStringNotContainsString("  {$m[1]} arrives", $unload[0], 'unloaded by someone else');
        }
    }

    /**
     * Pottery night: hosted by at least one pottery trainer (two when there are enough), and the
     * studio holds at most 10 people, hosts included, however many would like to come.
     *
     * Why: the studio's size limits pottery night, and trainers host it.
     */
    public function test_pottery_night_is_hosted_and_holds_at_most_ten(): void
    {
        $events = (require self::DATA.'/devseed-config.php')['simulation']['events'];
        $events['pottery_night']['chance'] = 3;     // everyone invited who is keen comes
        $lines = $this->simulate(['events' => ['pottery_night' => $events['pottery_night']]], '2018-03-01');

        $nights = preg_grep('/  Pottery night in the pottery studio, hosted by (.+): (\d+) more members$/', $lines);
        $this->assertNotEmpty($nights);
        foreach ($nights as $line) {
            preg_match('/hosted by (.+): (\d+) more members/', $line, $m);
            $hosts = preg_split('/, | and /', $m[1]);
            $this->assertLessThanOrEqual(10, count($hosts) + (int) $m[2], $line);
            $date = substr($line, 0, 10);
            $this->assertCount(count($hosts) + (int) $m[2], preg_grep('/^'.$date.' .*  .+ (arrives|comes in with another member) .* to come to pottery night/', $lines), $line);
        }
    }

    /**
     * The board meets on the first Thursday of the month, in person.
     *
     * Why: the board meeting brings directors and team leads into the building on a fixed night.
     */
    public function test_the_board_meets_on_the_first_thursday(): void
    {
        $lines = $this->simulate([], '2018-02-10');

        $meetings = array_values(preg_grep('/  The board meeting: \d+ directors, with \d+ team leads and trainers$/', $lines));
        $this->assertCount(2, $meetings);
        $this->assertStringStartsWith('2018-01-04 19:00', $meetings[0]);
        $this->assertStringStartsWith('2018-02-01 19:00', $meetings[1]);
    }

    private function plannedSettings(): array
    {
        return (require self::DATA.'/devseed-config.php')['simulation']['planned_training'];
    }

    // The time of the first line matching the pattern, as a timestamp.
    private function timeOf(array $lines, string $pattern): ?int
    {
        foreach ($lines as $line) {
            if (preg_match($pattern, $line)) {
                return strtotime(substr($line, 0, 16));
            }
        }

        return null;
    }
}
