<?php

namespace App\DevSeed;

use RuntimeException;

/** Thrown when a rollback would leave records pointing at removed ones; nothing was changed. */
final class RollbackRefused extends RuntimeException
{
    /** @param  array<string, int[]>  $orphans  "table.column" => ids of the rows that would point at nothing */
    public function __construct(public readonly array $orphans)
    {
        parent::__construct('The rollback was undone, because it would leave records pointing at removed ones: '
            .collect($orphans)->map(fn ($ids, $where) => "$where (ids ".implode(', ', array_slice($ids, 0, 10)).(count($ids) > 10 ? ', ...' : '').')')->implode('; ')
            .'. Remove those records too, or keep what they point at.');
    }
}
