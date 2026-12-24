<?php

namespace App\DevSeed;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Seeded random numbers for the development seed generator. The same seed always gives the same
 * sequence, so a run can be repeated exactly.
 */
final class Rng
{
    private Randomizer $r;

    public function __construct(int $seed)
    {
        $this->r = new Randomizer(new Mt19937($seed));
    }

    // A generator whose sequence depends only on the given parts (used for per-person traits and
    // decisions, so they come out the same whenever and in whatever order they are asked for).
    public static function for(mixed ...$parts): self
    {
        return new self(hexdec(substr(hash('sha256', implode(':', $parts)), 0, 7)));
    }

    public function float(): float
    {
        return $this->r->nextFloat();
    }

    public function chance(float $p): bool
    {
        return $p > 0 && $this->r->nextFloat() < $p;
    }

    public function int(int $min, int $max): int
    {
        return $this->r->getInt($min, $max);
    }

    public function pick(array $items): mixed
    {
        return $items[array_keys($items)[$this->r->getInt(0, count($items) - 1)]];
    }

    // A key of $weights, chosen in proportion to its weight.
    public function weighted(array $weights): int|string
    {
        $total = array_sum($weights);
        $x = $this->r->nextFloat() * $total;
        foreach ($weights as $key => $w) {
            $x -= $w;
            if ($x < 0) {
                return $key;
            }
        }

        return array_key_last($weights);
    }

    // A value drawn from a spread given as percentiles (['p10' => 1, 'p50' => 4, 'p90' => 12]):
    // straight lines between the given points, and a short extension beyond the ends.
    public function fromPercentiles(array $percentiles): float
    {
        $points = [];
        foreach ($percentiles as $key => $value) {
            $points[] = [(int) substr($key, 1) / 100, (float) $value];
        }
        usort($points, fn ($a, $b) => $a[0] <=> $b[0]);
        $qs = array_column($points, 0);
        $vs = array_column($points, 1);
        // extend to 0 and 1 by half the neighbouring step, never below zero
        $first = max(0.0, $vs[0] - ($vs[1] - $vs[0]) / 2);
        $last = $vs[count($vs) - 1] + ($vs[count($vs) - 1] - $vs[count($vs) - 2]) / 2;
        array_unshift($qs, 0.0);
        array_unshift($vs, $first);
        $qs[] = 1.0;
        $vs[] = $last;

        $u = $this->r->nextFloat();
        for ($i = 1; $i < count($qs); $i++) {
            if ($u <= $qs[$i]) {
                $t = ($u - $qs[$i - 1]) / max(1e-9, $qs[$i] - $qs[$i - 1]);

                return $vs[$i - 1] + $t * ($vs[$i] - $vs[$i - 1]);
            }
        }

        return $last;
    }

    public function shuffle(array $items): array
    {
        return $this->r->shuffleArray($items);
    }
}
