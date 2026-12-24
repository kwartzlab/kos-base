<?php

namespace App\DevSeed;

/**
 * The Generate data page's sliders: their definitions (the 'sliders' block of devseed-config.php),
 * their starting values, and how a moved slider changes the simulation's settings for one run.
 * The config file is never written.
 *
 * Three sliders set a value the simulation reads directly. The other four (retention, hiatus,
 * trained, visiting) are targets the calibration aims at, so moving one scales the matching
 * CALIBRATED knob by how far the slider moved: an approximation, monotonic and easy to reason
 * about, not a recalibration.
 */
final class Sliders
{
    /** The slider definitions, keyed by name. */
    public static function definitions(array $settings): array
    {
        return $settings['sliders'] ?? [];
    }

    /** Each slider's starting value, read from the settings it controls. */
    public static function defaults(array $settings): array
    {
        $values = [];
        foreach (self::definitions($settings) as $name => $def) {
            $value = data_get($settings, $def['path']);
            if (is_array($value)) {
                // A by-year table: the slider starts at its last (most recent) year.
                ksort($value);
                $value = end($value);
            }
            $values[$name] = (float) $value;
        }

        return $values;
    }

    /**
     * Keeps only known sliders with numbers, held to each slider's range.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, float>
     */
    public static function clean(array $settings, array $values): array
    {
        $clean = [];
        foreach (self::definitions($settings) as $name => $def) {
            if (isset($values[$name]) && is_numeric($values[$name])) {
                $clean[$name] = min((float) $def['max'], max((float) $def['min'], (float) $values[$name]));
            }
        }

        return $clean;
    }

    /** The settings with the moved sliders applied. Sliders left at their starting value change nothing. */
    public static function apply(array $settings, array $values): array
    {
        $defaults = self::defaults($settings);
        $sim = &$settings['simulation'];
        foreach (self::clean($settings, $values) as $name => $v) {
            $d = $defaults[$name];
            if (abs($v - $d) < 1e-9) {
                continue;
            }
            switch ($name) {
                case 'growth':
                    // The per-year table would override per_week for the years it lists.
                    $settings['applications']['per_week'] = $v;
                    $settings['applications']['per_year'] = [];
                    break;
                case 'admitted':
                    $o = $settings['applications']['outcomes'];
                    $rest = $o['abandoned'] + $o['denied'];
                    $settings['applications']['outcomes'] = [
                        'admitted' => $v,
                        'abandoned' => $rest > 0 ? (1 - $v) * $o['abandoned'] / $rest : 1 - $v,
                        'denied' => $rest > 0 ? (1 - $v) * $o['denied'] / $rest : 0.0,
                    ];
                    break;
                case 'retention':
                    // Staying a year with a steady daily chance of leaving: r = exp(-k * rate),
                    // so the rate scales with ln(r).
                    $settings['retention']['after_months'][12] = $v;
                    $sim['leave_scale'] *= log(max($v, 0.01)) / log(max(min($d, 0.99), 0.01));
                    break;
                case 'hiatus':
                    $settings['hiatus']['per_member_year'] = $v;
                    $sim['hiatus_scale'] *= $d > 0 ? $v / $d : 1;
                    break;
                case 'trained':
                    // Scaled by the odds, so values near 100% stay reachable.
                    $odds = fn (float $p) => min($p, 0.99) / (1 - min($p, 0.99));
                    $settings['training']['trained_share'] = $v;
                    $sim['training_chance_per_hour'] *= $odds($d) > 0 ? $odds($v) / $odds($d) : 1;
                    break;
                case 'visiting':
                    $settings['visits']['monthly_visiting_share'] = $v;
                    $sim['keenness_scale'] *= $d > 0 ? $v / $d : 1;
                    break;
                case 'pronouns':
                    $factor = $d > 0 ? $v / $d : 0;
                    foreach ($settings['profile']['pronouns_stated_share_by_year'] as $year => $share) {
                        $settings['profile']['pronouns_stated_share_by_year'][$year] = $d > 0 ? min(1.0, $share * $factor) : $v;
                    }
                    break;
            }
        }

        return $settings;
    }
}
