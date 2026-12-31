<?php

namespace App\DevSeed;

use App\Models\User;
use App\Support\AuditRedacted;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Rolls a development database back to the start of a day (lab time), so the generator can run
 * that stretch again, as often as needed, with other settings. Behind devseed:rollback and the
 * Roll back data page.
 *
 * Two modes:
 * - 'synthetic': removes everything the generator made from that day on. Real records made since
 *   (by using kOS) are listed; each is removed too unless the developer chooses to keep it. A
 *   real record that cannot exist without a removed one (a training for a member who is removed)
 *   is always removed.
 * - 'everything': goes back in time: removes every record made from that day on, synthetic or real.
 *
 * Changes are undone from the audit log, newest first: a created row is deleted, an updated row
 * gets its old values back, a deleted row is put back. Swipes (no audit entry) are deleted by their
 * tag or date. Then the marker moves back to the day before, so the next run starts on that day.
 *
 * It all happens in one transaction, with a check that nothing is left pointing at a removed row
 * (References): if anything would be, the whole rollback is undone and the records are listed.
 */
final class Rollback
{
    // Tables kOS writes without an audit entry; rows made from the rollback day on are removed or
    // kept like other real records. (Rows a device updates in place cannot be put back.)
    public const UNAUDITED = ['authentications', 'gatekeeper_statuses', 'user_skills', 'user_socials',
        'form_submission_outbox', 'notifications', 'reports', 'api_tokens'];

    public function __construct(private Runner $runner) {}

    /**
     * What a rollback to $date would do, without changing anything.
     *
     * @param  int|null  $viewer  the member looking (to warn if their own account would go)
     */
    public function plan(string $date, string $mode = 'synthetic', ?int $viewer = null): array
    {
        $work = $this->work($date, $mode, []);
        $plan = $work['plan'];
        if ($viewer !== null && isset($work['removed']['users'][$viewer])) {
            $plan['warnings'][] = 'Your own account was created on or after this day and will be removed: you will be logged out.';
        }

        return $plan;
    }

    /**
     * Rolls back to the start of $date (lab time).
     *
     * @param  string[]  $keep  keys of real records (from plan()) to keep; ignored in 'everything' mode and for records that must go
     * @return array the plan as carried out, with 'done' counts
     *
     * @throws RuntimeException when the rollback cannot be done (nothing is changed)
     */
    public function execute(string $date, string $mode = 'synthetic', array $keep = []): array
    {
        return Runner::exclusively(function () use ($date, $mode, $keep) {
            SyntheticDataGuard::assertSafe();
            $photos = [];
            $result = DB::transaction(function () use ($date, $mode, $keep, &$photos) {
                $work = $this->work($date, $mode, $keep);
                $before = References::orphans();
                $photos = DB::table('users')->whereIn('id', array_keys($work['removed']['users'] ?? []))
                    ->whereNotNull('photo')->pluck('photo')->all();

                $done = $this->undo($work);

                $added = References::added($before, References::orphans());
                if ($added) {
                    throw new RollbackRefused($added);
                }
                DbWriter::writeMarker($work['from']->subHour());

                return $work['plan'] + ['done' => $done];
            });
            foreach ($photos as $photo) {
                File::delete(File::glob(public_path('storage/images/users/'.basename($photo).'*')));
            }

            return $result;
        });
    }

    /** Works out everything: the plan to show, and what exactly to undo. */
    private function work(string $date, string $mode, array $keep): array
    {
        if (! in_array($mode, ['synthetic', 'everything'], true)) {
            throw new RuntimeException("Unknown mode: $mode.");
        }
        $settings = $this->runner->settings();
        $tz = $settings['lab']['timezone'];
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, $tz);
        if ($day === false || $day->format('Y-m-d') !== $date) {
            throw new RuntimeException("Not a date: $date.");
        }
        $from = $day->utc();
        $start = CarbonImmutable::parse($settings['start_date'], $tz)->utc();
        if ($from < $start) {
            throw new RuntimeException("The generated history starts on {$settings['start_date']}; it cannot be rolled back further.");
        }
        $marker = DbWriter::readMarker();
        if ($marker === null || $from > $marker) {
            throw new RuntimeException('Nothing has been generated on or after '.$date.'; the last generated hour is '
                .($marker ? $marker->setTimezone($tz)->format('Y-m-d H:00') : 'none').'.');
        }
        // kOS stores its timestamps in the app's timezone (lab time); swipes keep created_at in
        // UTC, as the devices send it (and as the generator writes it).
        $t = $from->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
        $tUtc = $from->format('Y-m-d H:i:s');

        // Synthetic: the generator's audit entries and swipes from that moment on.
        $synthetic = DB::table('audits')->where('tags', DbWriter::TAG)->where('created_at', '>=', $t)->orderBy('id')->get();
        $removed = [];
        foreach ($synthetic as $a) {
            if ($a->event === 'created' && ($table = References::tableOf($a->auditable_type))) {
                $removed[$table][(int) $a->auditable_id] = true;
            }
        }

        // Real: audit entries without a tag, grouped by the row they are about; and rows in
        // tables without audits, made from that moment on.
        $items = [];
        foreach (DB::table('audits')->whereNull('tags')->where('created_at', '>=', $t)->orderBy('id')->get() as $a) {
            $table = References::tableOf($a->auditable_type);
            $key = 'audit:'.$a->auditable_type.':'.$a->auditable_id;
            $items[$key] ??= ['kind' => 'audit', 'type' => $a->auditable_type, 'table' => $table, 'id' => (int) $a->auditable_id, 'audits' => []];
            $items[$key]['audits'][] = $a;
        }
        $rows = [];
        foreach (self::UNAUDITED as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'created_at')) {
                continue;
            }
            $q = DB::table($table)->where('created_at', '>=', $table === 'authentications' ? $tUtc : $t);
            if ($table === 'authentications') {
                $q->where(fn ($w) => $w->whereNull('meta_data')->orWhere('meta_data', '<>', DbWriter::SWIPE_META));
            }
            $rows[$table] = $q->orderBy('id')->get()->keyBy('id')->all();
        }

        // Records that must go: about a removed row, by a removed member, or pointing at a
        // removed row. Repeated until nothing changes, since each one may take others with it.
        $locked = [];
        $lockedRows = [];
        do {
            $changed = false;
            foreach ($items as $key => $item) {
                if (isset($locked[$key])) {
                    continue;
                }
                $reason = $this->mustGo($item, $removed);
                if ($reason !== null) {
                    $locked[$key] = $reason;
                    $changed = true;
                    if ($item['table'] && collect($item['audits'])->contains('event', 'created')) {
                        $removed[$item['table']][$item['id']] = true;
                    }
                }
            }
            foreach ($rows as $table => $list) {
                foreach ($list as $id => $row) {
                    if (! isset($lockedRows[$table][$id]) && ($why = References::pointsInto($table, $row, $removed)) !== null) {
                        $lockedRows[$table][$id] = $why;
                        $removed[$table][$id] = true;
                        $changed = true;
                    }
                }
            }
        } while ($changed);

        // What goes: everything synthetic, the real records that must, and the rest unless kept.
        $everything = $mode === 'everything';
        $keep = array_flip($everything ? [] : $keep);
        $undo = $synthetic->all();
        $real = [];
        foreach ($items as $key => $item) {
            $goes = $everything || isset($locked[$key]) || ! isset($keep[$key]);
            if ($goes) {
                array_push($undo, ...$item['audits']);
                if ($item['table'] && collect($item['audits'])->contains('event', 'created')) {
                    $removed[$item['table']][$item['id']] = true;
                }
            }
            $real[$key] = $this->describe($item) + [
                'locked' => $everything || isset($locked[$key]),
                'reason' => $everything ? 'Going back in time removes everything.' : ($locked[$key] ?? null),
                'remove' => $goes,
            ];
        }
        $deleteRows = [];
        foreach ($rows as $table => $list) {
            if (! $list) {
                continue;
            }
            $must = array_intersect_key($list, $lockedRows[$table] ?? []);
            $other = array_diff_key($list, $must);
            $name = str_replace('_', ' ', $table);
            if ($must) {
                $real["rows:$table:must"] = ['label' => count($must)." real $name rows", 'detail' => 'Pointing at records being removed',
                    'locked' => true, 'reason' => 'They point at records being removed.', 'remove' => true];
                $deleteRows[$table] = array_keys($must);
            }
            if ($other) {
                $goes = $everything || ! isset($keep["rows:$table:other"]);
                $real["rows:$table:other"] = ['label' => count($other)." real $name rows", 'detail' => 'Made on or after '.$date,
                    'locked' => $everything, 'reason' => $everything ? 'Going back in time removes everything.' : null, 'remove' => $goes];
                if ($goes) {
                    $deleteRows[$table] = array_merge($deleteRows[$table] ?? [], array_keys($other));
                    foreach ($other as $id => $row) {
                        $removed[$table][$id] = true;
                    }
                }
            }
        }
        usort($undo, fn ($a, $b) => $b->id <=> $a->id);

        $count = fn (string $table) => count($removed[$table] ?? []);
        $swipes = DB::table('authentications')->where('meta_data', DbWriter::SWIPE_META)->where('created_at', '>=', $tUtc)->count();

        return [
            'from' => $from,
            'removed' => $removed,
            'undo' => $undo,
            'deleteRows' => $deleteRows,
            'plan' => [
                'date' => $date,
                'mode' => $mode,
                'synthetic' => [
                    'members' => collect($synthetic)->where('event', 'created')->where('auditable_type', User::class)->count(),
                    'records' => collect($synthetic)->where('event', 'created')->count(),
                    'changes' => collect($synthetic)->whereIn('event', ['updated', 'deleted'])->count(),
                    'swipes' => $swipes,
                    'by_type' => collect($synthetic)->where('event', 'created')->countBy(fn ($a) => class_basename($a->auditable_type))->sortDesc()->all(),
                ],
                'real' => $real,
                'warnings' => [],
                'removed_members' => $count('users'),
            ],
        ];
    }

    // Why a real record cannot be kept, or null if it can.
    private function mustGo(array $item, array $removed): ?string
    {
        if ($item['table'] && isset($removed[$item['table']][$item['id']])) {
            return 'It is about a record being removed.';
        }
        foreach ($item['audits'] as $a) {
            if ($a->user_id && isset($removed['users'][(int) $a->user_id])) {
                return 'It was made by a member being removed.';
            }
        }
        if ($item['table'] && collect($item['audits'])->contains('event', 'created')) {
            $row = DB::table($item['table'])->find($item['id']);
            if ($row && ($why = References::pointsInto($item['table'], $row, $removed)) !== null) {
                return "It points at a record being removed ($why).";
            }
        }

        return null;
    }

    // A line for the page: what the record is, who made it and when.
    private function describe(array $item): array
    {
        $first = $item['audits'][0];
        $last = end($item['audits']);
        $events = collect($item['audits'])->pluck('event')->unique()->implode(', ');
        $name = function ($id) {
            $u = $id ? DB::table('users')->where('id', $id)->first(['first_name', 'last_name']) : null;

            return $u ? trim("$u->first_name $u->last_name") : null;
        };
        $values = json_decode((string) ($last->new_values && $last->new_values !== '[]' ? $last->new_values : $last->old_values), true) ?: [];
        $about = $item['type'] === User::class ? $name($item['id']) : $name($values['user_id'] ?? null);
        $by = $name($last->user_id);
        $when = substr($first->created_at, 0, 16).(count($item['audits']) > 1 ? ' to '.substr($last->created_at, 0, 16) : '');

        return [
            'label' => class_basename($item['type'])." #{$item['id']}: $events",
            'detail' => ($about ? "about $about; " : '').($by ? "by $by, " : 'by kOS, ').$when,
        ];
    }

    /** Undoes the changes, newest first; returns counts. */
    private function undo(array $work): array
    {
        $done = ['deleted' => 0, 'restored' => 0, 'reverted' => 0, 'rows' => 0, 'audits' => 0];
        $created = [];
        foreach ($work['undo'] as $a) {
            if ($a->event === 'created' && ($table = References::tableOf($a->auditable_type))) {
                $created[$table][(int) $a->auditable_id] = true;
            }
        }
        $undoIds = array_flip(array_map(fn ($a) => (int) $a->id, $work['undo']));

        foreach ($work['undo'] as $a) {
            $table = References::tableOf($a->auditable_type);
            $id = (int) $a->auditable_id;
            if ($table === null || isset($created[$table][$id])) {
                continue;  // a row made in the window is deleted below, whatever happened to it since
            }
            if ($a->event === 'updated') {
                $old = json_decode((string) $a->old_values, true) ?: [];
                // A field a kept, later audit entry changed stays as that entry left it.
                $later = DB::table('audits')->where('auditable_type', $a->auditable_type)->where('auditable_id', $id)
                    ->where('event', 'updated')->where('id', '>', $a->id)->get()
                    ->reject(fn ($k) => isset($undoIds[(int) $k->id]))
                    ->flatMap(fn ($k) => array_keys(json_decode((string) $k->new_values, true) ?: []))->flip()->all();
                $old = array_intersect_key(array_diff_key($old, $later), array_flip(Schema::getColumnListing($table)));
                // The audit log keeps no password hash. The generator only swaps between its two
                // development hashes, so the old one is the other of the two; any other hash (a real
                // change) stays as it is, like any other redacted value.
                if (($old['password'] ?? null) === AuditRedacted::MARKER) {
                    $now = array_search(DB::table($table)->where('id', $id)->value('password'), DbWriter::PASSWORD_HASHES, true);
                    $old['password'] = $now === false ? AuditRedacted::MARKER : DbWriter::PASSWORD_HASHES[1 - $now];
                }
                $old = array_filter($old, fn ($v) => $v !== AuditRedacted::MARKER);
                if ($old && DB::table($table)->where('id', $id)->exists()) {
                    DB::table($table)->where('id', $id)->update($old);
                    $done['reverted']++;
                }
            } elseif ($a->event === 'deleted' && ! DB::table($table)->where('id', $id)->exists()) {
                $row = json_decode((string) $a->old_values, true) ?: [];
                $columns = Schema::getColumnListing($table);
                $row = array_intersect_key($row + ['id' => $id], array_flip($columns));
                // The audit log keeps no password hash: a restored member gets the development
                // password ("secret"), like everyone else in a synthetic database.
                foreach ($row as $column => $value) {
                    if ($value === AuditRedacted::MARKER) {
                        $row[$column] = $column === 'password' ? DbWriter::PASSWORD_HASHES[0] : null;
                    }
                }
                // Real (and older) audit entries leave the timestamps out: take them from the
                // entry that recorded the row's creation.
                $made = DB::table('audits')->where('auditable_type', $a->auditable_type)->where('auditable_id', $id)
                    ->where('event', 'created')->orderBy('id')->value('created_at');
                foreach (['created_at', 'updated_at'] as $stamp) {
                    if (in_array($stamp, $columns, true) && ! array_key_exists($stamp, $row)) {
                        $row[$stamp] = $made;
                    }
                }
                DB::table($table)->insert($row);
                $done['restored']++;
            }
        }
        foreach ($created as $table => $ids) {
            foreach (array_chunk(array_keys($ids), 500) as $chunk) {
                $done['deleted'] += DB::table($table)->whereIn('id', $chunk)->delete();
            }
        }
        foreach ($work['deleteRows'] as $table => $ids) {
            foreach (array_chunk($ids, 500) as $chunk) {
                $done['rows'] += DB::table($table)->whereIn('id', $chunk)->delete();
            }
        }
        $done['rows'] += DB::table('authentications')->where('meta_data', DbWriter::SWIPE_META)
            ->where('created_at', '>=', $work['from']->format('Y-m-d H:i:s'))->delete();
        foreach (array_chunk(array_map(fn ($a) => (int) $a->id, $work['undo']), 500) as $chunk) {
            $done['audits'] += DB::table('audits')->whereIn('id', $chunk)->delete();
        }
        if (Schema::hasTable('sessions') && Schema::hasColumn('sessions', 'user_id') && ! empty($work['removed']['users'])) {
            DB::table('sessions')->whereIn('user_id', array_keys($work['removed']['users']))->delete();
        }

        return $done;
    }
}
