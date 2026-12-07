<?php

namespace Tests\Synthesizer;

use App\DevSeed\NullWriter;
use App\DevSeed\Simulator;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Key fobs and the new member orientation in the generator (App\DevSeed\Simulator), added in
 * December 2026: members join at an orientation on a Tuesday evening and get their fob there;
 * some pay but never come; the Front Door is open on Tuesday evenings; now and then a member
 * forgets their fob. Runs 2018 in memory from the base seed's founders (no database) and reads
 * the log.
 *
 * Why: these decide which visits leave door swipes in the data, and members without a fob must
 * never be trained or show up in the building.
 */
final class FobsAndOrientationTest extends TestCase
{
    private const DATA = __DIR__.'/../../database/seeders/data';

    private static ?array $year = null;

    /** The log of 2018 (simulated once for all the tests here). */
    private function year(): array
    {
        if (self::$year === null) {
            $lines = [];
            $founders = count(require self::DATA.'/founders.php');
            $sim = new Simulator(new NullWriter($founders + 1), self::DATA, function ($line) use (&$lines) {
                $lines[] = $line;
            });
            $sim->loadBaseFiles();
            $tz = $sim->setting('lab.timezone');
            $sim->run(CarbonImmutable::parse('2018-01-01 00:00', $tz)->utc(), CarbonImmutable::parse('2019-01-01 00:00', $tz)->utc(), 20180101);
            self::$year = $lines;
        }

        return self::$year;
    }

    /**
     * Members join at their orientation on a Tuesday evening: they come in through the Front Door
     * a few minutes before they get their fob.
     *
     * Why: new members get their fob at orientation, so they cannot swipe in that night.
     */
    public function test_members_join_at_a_tuesday_orientation_through_the_front_door(): void
    {
        $lines = $this->year();
        $joins = preg_grep('/  (.+) joins as a member at their new member orientation and gets a key fob$/', $lines);

        $this->assertNotEmpty($joins);
        foreach ($joins as $line) {
            $this->assertSame('Tue', date('D', strtotime(substr($line, 0, 10))), $line);
            preg_match('/^(\S+) \S+  (.+) joins as a member/', $line, $m);
            $in = $this->first($lines, '/^'.$m[1].' .*  '.preg_quote($m[2], '/').' arrives through the Front Door, open for the evening, to receive new member orientation and get a fob$/');
            $this->assertNotNull($in, $line);
            $this->assertLessThanOrEqual(strtotime(substr($line, 0, 16)), strtotime(substr($in, 0, 16)), $line);
        }
    }

    /**
     * A member who pays but does not come for their orientation never comes in or gets trained,
     * unless they come for a later orientation, on a Tuesday within 90 days.
     *
     * Why: without a fob a member cannot get in on their own, and members without a fob are not
     * trained.
     */
    public function test_a_member_who_skips_orientation_stays_away_until_a_later_tuesday(): void
    {
        $lines = $this->year();
        $noShows = preg_grep('/  (.+) pays and becomes a member, but does not come in for their new member orientation \(no key fob\)$/', $lines);

        $this->assertNotEmpty($noShows);
        foreach ($noShows as $line) {
            preg_match('/^(\S+) \S+  (.+) pays and becomes/', $line, $m);
            [, $joined, $name] = $m;
            $q = preg_quote($name, '/');
            $late = $this->first($lines, "/  $q finally comes in for their new member orientation/");
            $until = $late ? substr($late, 0, 10) : '9999';      // the day of their later orientation
            foreach (preg_grep("/  ($q (arrives|comes in|tests)|.+ (trains|authorizes) $q on )/", $lines) as $seen) {
                $this->assertGreaterThanOrEqual($until, substr($seen, 0, 10), "before any fob: $seen");
            }
            if ($late) {
                $this->assertSame('Tue', date('D', strtotime(substr($late, 0, 10))), $late);
                $this->assertLessThanOrEqual(90, (strtotime(substr($late, 0, 10)) - strtotime($joined)) / 86400, $late);
            }
        }
    }

    /**
     * About 2 or 3 members a week forget their fob; someone lets them in, and they start no tool
     * that visit.
     *
     * Why: members are asked not to let others in, so it is rare, and a tool with a device needs
     * the fob.
     */
    public function test_forgotten_fobs_are_rare_and_stop_tool_use(): void
    {
        $lines = $this->year();
        $forgot = preg_grep('/  (.+) comes in with another member to .+ \(they left their key fob at home\)$/', $lines);

        $this->assertGreaterThanOrEqual(52 * 1.5, count($forgot));
        $this->assertLessThanOrEqual(52 * 3.5, count($forgot));
        foreach (array_slice($forgot, 0, 40, true) as $i => $line) {
            preg_match('/  (.+) comes in with another member/', $line, $m);
            $q = preg_quote($m[1], '/');
            for ($j = $i + 1; $j < count($lines) && ! preg_match("/  $q leaves/", $lines[$j]); $j++) {
                $this->assertDoesNotMatchRegularExpression("/  $q (starts|tests their key fob on) the /", $lines[$j], $line);
            }
        }
    }

    /**
     * Only on Tuesday evenings do members with a fob walk in through the Front Door, and most still
     * swipe in (the user's estimate: 80 to 90%).
     *
     * Why: the Front Door has no gatekeeper and is open on Tuesday evenings only.
     */
    public function test_the_front_door_is_open_on_tuesday_evenings_only(): void
    {
        $lines = $this->year();
        $front = preg_grep('/ arrives through the Front Door, open for the evening, to (?!receive new member orientation)/', $lines);
        $swiped = 0;
        foreach ($lines as $line) {
            $t = substr($line, 11, 5);
            if (date('D', strtotime(substr($line, 0, 10))) === 'Tue' && $t >= '19:00' && $t < '21:00'
                && preg_match('/ arrives( by bike)? through the Members Entrance/', $line)) {
                $swiped++;
            }
        }

        $this->assertNotEmpty($front);
        foreach ($front as $line) {
            $this->assertSame('Tue', date('D', strtotime(substr($line, 0, 10))), $line);
            $this->assertGreaterThanOrEqual('19:00', substr($line, 11, 5), $line);
            $this->assertLessThan('21:00', substr($line, 11, 5), $line);
        }
        $share = count($front) / (count($front) + $swiped);
        $this->assertGreaterThan(0.05, $share);
        $this->assertLessThan(0.3, $share);
    }

    /**
     * New members at their orientation sometimes sit in on the evening's interviews.
     *
     * Why: at the real lab new members are encouraged to sit in on an interview on their first
     * night.
     */
    public function test_new_members_sit_in_on_interviews_at_their_orientation(): void
    {
        $lines = $this->year();
        $sat = 0;
        foreach (preg_grep('/  Interview: .+, interviewed by (.+)$/', $lines) as $line) {
            preg_match('/interviewed by (.+)$/', $line, $m);
            foreach (preg_split('/, | and /', $m[1]) as $name) {
                if (preg_grep('/^'.substr($line, 0, 10).' .*  '.preg_quote($name, '/').' joins as a member at their new member orientation/', $lines)) {
                    $sat++;
                }
            }
        }

        $this->assertGreaterThan(0, $sat);
    }

    // The first line matching the pattern.
    private function first(array $lines, string $pattern): ?string
    {
        foreach ($lines as $line) {
            if (preg_match($pattern, $line)) {
                return $line;
            }
        }

        return null;
    }
}
