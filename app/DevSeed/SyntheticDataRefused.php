<?php

namespace App\DevSeed;

use RuntimeException;

/** Thrown when the synthetic data guard refuses: this server or database may not be written to. */
final class SyntheticDataRefused extends RuntimeException
{
    public function __construct(public readonly array $reasons)
    {
        parent::__construct('Synthetic data tools refused: '.implode(' ', $reasons));
    }
}
