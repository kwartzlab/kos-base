<?php

namespace App\DevSeed;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which columns point at rows in other tables. kOS's database defines no foreign keys, so this
 * map stands in for them: the rollback uses it to find records that depend on the ones it
 * removes, and to check that it leaves nothing pointing at a row that is gone.
 *
 * kOS itself already leaves some such rows (a swipe keeps the id of a key fob that was later
 * deleted), so the check compares before and after: a rollback may never add one.
 */
final class References
{
    // table => [column => the table it points at]. 0 and null mean "none".
    public const MAP = [
        'authentications' => ['user_id' => 'users', 'key_id' => 'keys', 'gatekeeper_id' => 'gatekeepers'],
        'authorizations' => ['user_id' => 'users', 'gatekeeper_id' => 'gatekeepers'],
        'form_submission_outbox' => ['form_submission_id' => 'form_submissions'],
        'form_submissions' => ['user_id' => 'users', 'form_id' => 'forms'],
        'gatekeeper_statuses' => ['gatekeeper_id' => 'gatekeepers', 'user_id' => 'users'],
        'gatekeepers' => ['team_id' => 'teams'],
        'keys' => ['user_id' => 'users'],
        'role_permissions' => ['role_id' => 'roles'],
        'team_assignments' => ['user_id' => 'users', 'team_id' => 'teams', 'gatekeeper_id' => 'gatekeepers', 'approved_by' => 'users'],
        'team_requests' => ['user_id' => 'users', 'team_id' => 'teams', 'gatekeeper_id' => 'gatekeepers'],
        'trainers' => ['user_id' => 'users', 'gatekeeper_id' => 'gatekeepers'],
        'training_attendees' => ['session_id' => 'training_sessions', 'user_id' => 'users'],
        'training_sessions' => ['gatekeeper_id' => 'gatekeepers', 'trainer_id' => 'users'],
        'user_certs' => ['user_id' => 'users'],
        'user_flags' => ['user_id' => 'users'],
        'user_roles' => ['user_id' => 'users', 'role_id' => 'roles'],
        'user_skills' => ['user_id' => 'users'],
        'user_socials' => ['user_id' => 'users'],
        'user_statuses' => ['user_id' => 'users', 'updated_by' => 'users'],
        'audits' => ['user_id' => 'users'],
    ];

    /** The references of one table that exist in this database. */
    public static function of(string $table): array
    {
        return array_filter(self::MAP[$table] ?? [], fn ($parent, $column) => Schema::hasTable($parent)
            && Schema::hasColumn($table, $column), ARRAY_FILTER_USE_BOTH);
    }

    /** Whether $row (a row of $table) points at any row listed in $removed (table => [id => true]). */
    public static function pointsInto(string $table, object|array $row, array $removed): ?string
    {
        $row = (array) $row;
        foreach (self::of($table) as $column => $parent) {
            $id = (int) ($row[$column] ?? 0);
            if ($id !== 0 && isset($removed[$parent][$id])) {
                return "$column → $parent #$id";
            }
        }

        return null;
    }

    /**
     * Every row that points at something missing: "table.column" => [row ids], plus
     * "audits.auditable" for audit entries whose row is gone without a deletion on record.
     */
    public static function orphans(): array
    {
        $found = [];
        foreach (array_keys(self::MAP) as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach (self::of($table) as $column => $parent) {
                $ids = DB::table("$table as c")->leftJoin("$parent as p", 'p.id', '=', "c.$column")
                    ->whereNotNull("c.$column")->where("c.$column", '<>', 0)->whereNull('p.id')
                    ->orderBy('c.id')->pluck('c.id')->all();
                if ($ids) {
                    $found["$table.$column"] = $ids;
                }
            }
        }
        foreach (DB::table('audits')->distinct()->pluck('auditable_type') as $type) {
            $table = self::tableOf($type);
            if ($table === null) {
                continue;
            }
            $ids = DB::table('audits as a')->leftJoin("$table as t", 't.id', '=', 'a.auditable_id')
                ->where('a.auditable_type', $type)->whereNull('t.id')
                ->whereNotExists(fn ($q) => $q->from('audits as d')->whereColumn('d.auditable_type', 'a.auditable_type')
                    ->whereColumn('d.auditable_id', 'a.auditable_id')->where('d.event', 'deleted'))
                ->orderBy('a.id')->pluck('a.id')->all();
            if ($ids) {
                $found["audits.auditable ($type)"] = array_merge($found["audits.auditable ($type)"] ?? [], $ids);
            }
        }

        return $found;
    }

    /** Rows in $after that were not in $before: what a change left pointing at nothing. */
    public static function added(array $before, array $after): array
    {
        $added = [];
        foreach ($after as $key => $ids) {
            $new = array_values(array_diff($ids, $before[$key] ?? []));
            if ($new) {
                $added[$key] = $new;
            }
        }

        return $added;
    }

    /** The table of an audited model class, or null if the class is unknown. */
    public static function tableOf(string $class): ?string
    {
        static $tables = [];
        if (! array_key_exists($class, $tables)) {
            $tables[$class] = class_exists($class) && is_subclass_of($class, Model::class)
                ? (new $class)->getTable() : null;
        }

        return $tables[$class];
    }
}
