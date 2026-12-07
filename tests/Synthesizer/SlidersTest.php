<?php

namespace Tests\Synthesizer;

use App\DevSeed\Simulator;
use App\DevSeed\Sliders;
use Tests\TestCase;

/**
 * The Generate data page's sliders (App\DevSeed\Sliders), added with the page in December 2026:
 * where each slider starts, and how moving one changes the settings the simulation runs with.
 * The settings come from the real data files (devseed-config.php and devseed-calibrated.php).
 *
 * Why: a slider that silently changes nothing, or changes the wrong thing, would make every test
 * built on generated data misleading. The config file itself must never change.
 */
final class SlidersTest extends TestCase
{
    private array $settings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings = Simulator::settings(database_path('seeders/data'));
    }

    /**
     * Every slider starts at the value it controls in the config; a by-year table starts at its
     * latest year.
     *
     * Why: the page must open showing what a run would do without touching anything.
     */
    public function test_sliders_start_at_the_config_values(): void
    {
        $d = Sliders::defaults($this->settings);

        $this->assertSame(['growth', 'admitted', 'retention', 'hiatus', 'trained', 'visiting', 'pronouns'], array_keys($d));
        $this->assertEqualsWithDelta($this->settings['applications']['per_week'], $d['growth'], 1e-9);
        $this->assertEqualsWithDelta($this->settings['retention']['after_months'][12], $d['retention'], 1e-9);
        $byYear = $this->settings['profile']['pronouns_stated_share_by_year'];
        ksort($byYear);
        $this->assertEqualsWithDelta(end($byYear), $d['pronouns'], 1e-9);
    }

    /**
     * Sliders left where they start change nothing at all.
     *
     * Why: opening the page and pressing Generate must give the same history as the command line.
     */
    public function test_unmoved_sliders_change_nothing(): void
    {
        $this->assertSame($this->settings, Sliders::apply($this->settings, Sliders::defaults($this->settings)));
        $this->assertSame($this->settings, Sliders::apply($this->settings, []));
    }

    /**
     * Unknown names and non-numbers are dropped, and values are held to each slider's range.
     *
     * Why: slider values arrive from a cookie and a form, so they cannot be trusted.
     */
    public function test_slider_values_are_cleaned(): void
    {
        $clean = Sliders::clean($this->settings, ['growth' => '99', 'admitted' => 'lots', 'nonsense' => 1, 'hiatus' => -1]);

        $this->assertSame(['growth' => 10.0, 'hiatus' => 0.0], $clean);
    }

    /**
     * Moving each slider changes its own part of the settings, in the right direction.
     *
     * Why: each slider has to drive the simulation knob it is named for; four of them scale a
     * calibrated knob rather than setting a value, which is easy to get backwards.
     */
    public function test_each_slider_moves_its_own_setting(): void
    {
        $s = $this->settings;
        $sim = $s['simulation'];

        $growth = Sliders::apply($s, ['growth' => 6]);
        $this->assertSame(6.0, $growth['applications']['per_week']);
        $this->assertSame([], $growth['applications']['per_year'], 'the per-year counts would override the slider');

        $admitted = Sliders::apply($s, ['admitted' => 0.6])['applications']['outcomes'];
        $this->assertEqualsWithDelta(1.0, array_sum($admitted), 1e-9);
        $this->assertSame(0.6, $admitted['admitted']);
        $this->assertGreaterThan($s['applications']['outcomes']['abandoned'], $admitted['abandoned']);

        $this->assertGreaterThan($sim['leave_scale'], Sliders::apply($s, ['retention' => 0.4])['simulation']['leave_scale'], 'fewer stay: leave more');
        $this->assertLessThan($sim['leave_scale'], Sliders::apply($s, ['retention' => 0.9])['simulation']['leave_scale'], 'more stay: leave less');

        $hiatus = Sliders::apply($s, ['hiatus' => 2 * $s['hiatus']['per_member_year']]);
        $this->assertEqualsWithDelta(2 * $sim['hiatus_scale'], $hiatus['simulation']['hiatus_scale'], 1e-9);

        $this->assertGreaterThan($sim['training_chance_per_hour'], Sliders::apply($s, ['trained' => 0.9])['simulation']['training_chance_per_hour']);
        $this->assertLessThan($sim['keenness_scale'], Sliders::apply($s, ['visiting' => 0.3])['simulation']['keenness_scale']);

        $pronouns = Sliders::apply($s, ['pronouns' => 1])['profile']['pronouns_stated_share_by_year'];
        $this->assertSame(1.0, max($pronouns));
        $this->assertLessThanOrEqual(1.0, max($pronouns), 'a share never goes past 100%');
    }
}
