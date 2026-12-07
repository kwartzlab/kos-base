<?php

namespace App\DevSeed;

use Carbon\CarbonImmutable;
use Faker\Factory;
use Faker\Generator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The development seed generator: an hour-by-hour simulation of the lab.
 *
 * Each simulated day it rolls who comes in, when and for how long; then it steps through the
 * hours. Every Tuesday evening there are interviews, the board decides five days later, and
 * approved applicants decide whether to join. People in the building at the same time meet:
 * trainers train members on their tools, and a trained member working alongside a trainer may
 * become one. Each night members may start a hiatus, leave or be suspended, more likely the
 * longer it has been since their last visit. Every action is written through a Writer and
 * logged as a line of "what happened", in time order.
 *
 * Everything random comes from seeded generators, so the same seed, settings and starting data
 * give the same history.
 */
final class Simulator
{
    public const LEFT = ['inactive', 'inactive-abandoned', 'terminated', 'inactive-in-memoriam'];

    private const DOWS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

    /** @var array<int, Person> */
    public array $people = [];

    /** @var array<int, array> gatekeeper id => ['name', 'type', 'team_id', 'device'] */
    public array $gatekeepers = [];

    /** @var array<int, string> */
    public array $teams = [];

    public array $teamLead = [];

    public array $roles = [];

    public array $board = [];

    public array $fobAssigners = [];

    public int $chair = 1;

    public int $boardTeam = 1;

    // statistics of the run, for calibration
    public array $visitDays = [];       // person id => ['Y-m' => days]

    public array $doorSwipes = [];      // gatekeeper id => count

    public array $applications = [];    // interview dates

    public array $outcomes = ['admitted' => 0, 'abandoned' => 0, 'denied' => 0];

    public array $trainingsBy = ['spontaneous' => 0, 'planned' => 0, 'group' => 0];

    public array $newTrainersBy = ['spontaneous' => 0, 'planned' => 0];

    public array $toolSessions = [];    // gatekeeper name => ['Y-m' => sessions]

    public array $toolSessionsDoor = ['with' => 0, 'without' => 0];   // allowed tool swipes, by whether the member swiped a door that day

    private array $s;                   // settings

    private Rng $rng;

    private array $visits = [];

    private array $interviewsToday = [];

    private array $log = [];

    private int $seq = 0;

    private array $emails = [];

    private array $usedAddresses = [];

    private array $addressPool = [];

    private array $doorByName = [];

    private array $gkByName = [];

    private array $teamByName = [];

    private ?Generator $faker = null;

    private int $traitSeed;

    private ?array $form = null;

    /** @var callable(string): void */
    private $out;

    // $settings: the settings to run with (for example with the page's sliders applied); null
    // reads them from the data files.
    public function __construct(private Writer $writer, private string $dataDir, callable $out, ?array $settings = null)
    {
        $this->s = $settings ?? self::settings($dataDir);
        $this->traitSeed = (int) $this->s['random_seed'];
        $this->out = $out;
        foreach (array_slice(gzfile($dataDir.'/address-pool.tsv.gz'), 1) as $line) {
            $this->addressPool[] = explode("\t", rtrim($line, "\n"));
        }
    }

    // The settings: devseed-config.php, with devseed-calibrated.php (if present) over 'simulation'.
    public static function settings(string $dataDir): array
    {
        $s = require $dataDir.'/devseed-config.php';
        if (is_file($dataDir.'/devseed-calibrated.php')) {
            $s['simulation'] = array_merge($s['simulation'], require $dataDir.'/devseed-calibrated.php');
        }

        return $s;
    }

    public function setting(string $key): mixed
    {
        return data_get($this->s, $key);
    }

    public function override(array $simulation): void
    {
        $this->s['simulation'] = array_merge($this->s['simulation'], $simulation);
    }

    // ---- starting state ------------------------------------------------------------------

    // The founders and the organization from the base seed's source files (for runs that do not
    // touch a database). Gives exactly what loadDatabase() reads after base-seed.sql is loaded.
    public function loadBaseFiles(): void
    {
        $org = require $this->dataDir.'/organization.php';
        foreach ($org['teams'] as $t) {
            $this->teams[$t['id']] = $t['name'];
        }
        foreach ($org['gatekeepers'] as $g) {
            $this->gatekeepers[$g['id']] = ['name' => $g['name'], 'type' => $g['type'], 'team_id' => $g['team_id'],
                'device' => $g['has_device'], 'enabled' => $g['status'] === 'enabled'];
        }
        foreach ($org['roles'] as $r) {
            $this->roles[$r['name']] = $r['id'];
        }
        $start = $this->s['start_date'];
        foreach (require $this->dataDir.'/founders.php' as $f) {
            $p = $this->newPerson($f['member_id'], ($f['first_preferred'] ?? $f['first_name']).' '.$f['last_name'], '');
            $p->founder = true;
            $this->memberIds[(int) $f['member_id']] = true;
            $p->status = 'active';
            $p->admittedOn = $start;
            $p->history[$start] = 'active';
            $p->keyId = $p->id;
            $p->keyRfid = md5(sprintf('%010d', $f['member_id']));
            $p->keysMade = 1;
            $p->onTeam = true;
            foreach ($f['trains'] as $g) {
                $p->trained[$g] = $start;
                $p->trains[$g] = true;
                $p->teams[(int) $this->gatekeepers[$g]['team_id']] = 'trainer';
            }
            foreach ($f['leads'] as $t) {
                $this->teamLead[$t] = $p->id;
                $p->teams[$t] = 'lead';
            }
            if (in_array('BoD', $f['roles'])) {
                $this->board[] = $p->id;
            }
            if (in_array('Key fob assigners', $f['roles'])) {
                $this->fobAssigners[] = $p->id;
            }
        }
        $this->finishLoading();
    }

    // Everyone and everything from the database, to carry on from where it stands.
    public function loadDatabase(string $today): void
    {
        foreach (DB::table('teams')->orderBy('id')->get() as $t) {
            $this->teams[$t->id] = $t->name;
        }
        foreach (DB::table('gatekeepers')->orderBy('id')->get() as $g) {
            $this->gatekeepers[$g->id] = ['name' => $g->name, 'type' => $g->type, 'team_id' => (int) $g->team_id,
                'device' => $g->ip_address !== null, 'enabled' => $g->status === 'enabled'];
        }
        $this->roles = DB::table('roles')->pluck('id', 'name')->all();
        $founderIds = range(1, count(require $this->dataDir.'/founders.php'));
        foreach (DB::table('users')->orderBy('id')->get() as $u) {
            $p = $this->newPerson($u->id, ($u->first_preferred ?: $u->first_name).' '.($u->last_preferred ?: $u->last_name), $u->email);
            $p->founder = in_array($u->id, $founderIds) && (int) $u->member_id === (int) $u->id;
            $this->memberIds[(int) $u->member_id] = true;
            $p->status = $u->status;
            $p->admittedOn = $u->date_admitted ? substr($u->date_admitted, 0, 10) : null;
            $p->leftOn = $u->date_withdrawn ? substr($u->date_withdrawn, 0, 10) : null;
            $p->km = $this->kmFor($u->address) ?? $p->km;
            if ($u->address) {
                $this->usedAddresses[$u->address] = true;
            }
        }
        $hiatusStart = [];
        foreach (DB::table('user_statuses')->orderBy('created_at')->orderBy('id')->get() as $st) {
            if (! isset($this->people[$st->user_id])) {
                continue;
            }
            $p = $this->people[$st->user_id];
            $d = substr($st->created_at, 0, 10);
            if ($d <= $today) {
                $p->history[$d] = $st->status;
                if ($st->status === 'hiatus') {
                    $hiatusStart[$p->id] = $d;
                }
                if ($st->status === 'suspended') {
                    $p->suspendedUntil = $this->suspensionEnd($p->id, $d);
                }
            } elseif ($st->status === 'active' && $p->status === 'hiatus') {
                $p->hiatusUntil = $d;
                $p->hiatusEndStatusId = $st->id;
                $p->hiatusReturns = $this->hiatusReturns($p->id, $hiatusStart[$p->id] ?? $today);
            }
        }
        foreach (DB::table('form_submissions')->where('special_form', 'new_user_app')->orderBy('id')->get() as $f) {
            if (isset($this->people[$f->user_id])) {
                $this->people[$f->user_id]->interviewOn = substr($f->created_at, 0, 10);
            }
        }
        foreach ($this->people as $p) {
            if ($p->status === 'applicant' && $p->interviewOn) {
                $this->decide($p);
            }
        }
        foreach (DB::table('keys')->orderBy('id')->get() as $k) {
            if (isset($this->people[$k->user_id])) {
                $p = $this->people[$k->user_id];
                $p->keyId = $k->id;
                $p->keyRfid = $k->rfid;
                $p->keysMade++;
            }
        }
        // fobs ever made, counting replaced ones (deleted from keys, but still in the audit log),
        // so a new fob never repeats an old code
        // (counted in PHP rather than with the database's JSON functions, which differ between
        // MySQL and SQLite)
        $made = [];
        foreach (DB::table('audits')->where(['auditable_type' => 'App\\Models\\Key', 'event' => 'created'])
            ->pluck('new_values') as $values) {
            $uid = (int) (json_decode((string) $values, true)['user_id'] ?? 0);
            $made[$uid] = ($made[$uid] ?? 0) + 1;
        }
        foreach ($made as $uid => $n) {
            if (isset($this->people[$uid])) {
                $this->people[$uid]->keysMade = max($this->people[$uid]->keysMade, $n);
            }
        }
        foreach (DB::table('authorizations')->orderBy('id')->get() as $a) {
            if (isset($this->people[$a->user_id])) {
                $p = $this->people[$a->user_id];
                $p->trained[$a->gatekeeper_id] = substr($a->created_at, 0, 10);
                $p->firstTrainedOn ??= substr($a->created_at, 0, 10);
            }
        }
        foreach (DB::table('team_assignments')->where('status', 'active')->get() as $t) {
            if (isset($this->people[$t->user_id])) {
                $p = $this->people[$t->user_id];
                $p->onTeam = true;
                $p->teams[(int) $t->team_id] = $t->team_role;
                if ($t->team_role === 'trainer') {
                    $p->trains[$t->gatekeeper_id] = true;
                }
                if ($t->team_role === 'lead') {
                    $this->teamLead[$t->team_id] ??= $p->id;
                }
            }
        }
        $doors = DB::table('gatekeepers')->where('type', 'doorway')->pluck('id');
        foreach (DB::table('authentications')->whereIn('gatekeeper_id', $doors)->where('result', 'allow')
            ->where('user_id', '>', 0)->groupBy('user_id')->selectRaw('user_id, MAX(lock_in) AS last')->get() as $v) {
            if (isset($this->people[$v->user_id])) {
                $this->people[$v->user_id]->lastVisitOn = substr($v->last, 0, 10);
            }
        }
        $holders = fn ($role) => DB::table('user_roles')->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('roles.name', $role)->orderBy('user_roles.user_id')->pluck('user_roles.user_id')->all();
        $this->board = $holders('BoD');
        $this->fobAssigners = $holders('Key fob assigners');
        $this->finishLoading();
    }

    private function finishLoading(): void
    {
        $this->boardTeam = array_search('Board of Directors', $this->teams) ?: array_key_first($this->teams);
        $this->chair = $this->teamLead[$this->boardTeam] ?? ($this->board[0] ?? 1);
        foreach ($this->gatekeepers as $id => $g) {
            if ($g['type'] === 'doorway' && $g['enabled']) {
                $this->doorByName[$g['name']] = $id;
            }
            $this->gkByName[$g['name']] = $id;
        }
        $this->teamByName = array_flip($this->teams);
        foreach ($this->people as $p) {
            if ($p->email !== '') {
                $this->emails[$p->email] = true;
            }
        }
    }

    // ---- running -------------------------------------------------------------------------

    /** Simulates every hour from $from up to (not including) $until, both UTC. */
    public function run(CarbonImmutable $from, CarbonImmutable $until, int $seed): void
    {
        $tz = $this->s['lab']['timezone'];
        $day = null;
        for ($h = $from; $h < $until; $h = $h->addHour()) {
            $local = $h->setTimezone($tz);
            $date = $local->toDateString();
            if ($date !== $day) {
                if ($day !== null) {
                    $this->writer->endDay($h->subHour());
                }
                $this->writer->beginDay();
                $day = $date;
                $this->rng = Rng::for($seed, $date);
                $this->planDay($local);
            }
            $this->hour($local);
            $this->writer->endHour();
            $this->flushLog();
        }
        if ($day !== null) {
            $this->clearBuilding($until);
            $this->writer->endDay($until->subHour());
        }
    }

    // At the end of a run everyone still in the building leaves, in the last minute, so the next
    // run starts with nobody in (visits only live in the generator's memory). What they had still
    // planned for the visit does not happen.
    private function clearBuilding(CarbonImmutable $until): void
    {
        $at = $until->subMinute()->setTimezone($this->s['lab']['timezone']);
        foreach ($this->visits as $v) {
            $p = $this->people[$v['p']];
            // still in: arrived before the end (a visit planned for later never starts), not yet gone
            if ($v['start'] < $until->getTimestamp() && $v['end'] >= $until->getTimestamp() && $p->status === 'active') {
                $this->say($at, "{$p->name} leaves: the run ends and the building is cleared");
            }
        }
        $this->visits = [];
        $this->flushLog();
    }

    private function planDay(CarbonImmutable $local): void
    {
        $date = $local->toDateString();
        // keep visits still going from the day before
        $midnight = $local->startOfDay()->getTimestamp();
        $this->visits = array_values(array_filter($this->visits, fn ($v) => $v['end'] > $midnight));
        $this->arranged = [];
        $this->activityToday = [];
        foreach ($this->people as $p) {
            if ($p->status === 'active' && $p->admittedOn !== null && $p->admittedOn < $date && $p->keyId !== null
                && $this->rng->chance($this->visitChance($p, $local))) {
                $this->visits[] = $this->makeVisit($p, $local, null);
            }
        }
        // follow-ups (collecting a print, unloading the kiln), unless they are coming in anyway
        foreach ($this->followUps[$date] ?? [] as [$id, $goal]) {
            $p = $this->people[$id];
            if ($p->status === 'active' && ! $this->comesToday($id, $midnight)) {
                $this->visits[] = $this->makeVisit($p, $local, null, null, $goal);
            }
        }
        unset($this->followUps[$date]);
        $this->interviewsToday = [];
        $this->orientedToday = [];
        $sim = $this->s['simulation'];
        if (self::DOWS[$local->dayOfWeekIso - 1] === $sim['interview_weekday']) {
            $this->openNight($local);
            // N +/- 1 interviews: the week's expected number, rounded at random so small
            // numbers average out right, then moved up or down by one
            $perWeek = isset($this->s['applications']['per_year'][$local->year])
                ? $this->s['applications']['per_year'][$local->year] / 52.18 : $this->s['applications']['per_week'];
            $expected = $perWeek * $this->s['applications']['seasonality'][$local->month];
            $n = (int) floor($expected) + ($this->rng->chance($expected - floor($expected)) ? 1 : 0);
            if ($n > 0) {
                $n += $this->rng->int(-1, 1);
            }
            $from = $local->setTimeFromTimeString($sim['interview_from'])->getTimestamp();
            $until = $local->setTimeFromTimeString($sim['interview_until'])->getTimestamp();
            for ($i = 0; $i < $n; $i++) {
                $this->interviewsToday[] = $this->rng->int($from, $until - 60);
            }
            sort($this->interviewsToday);
        }
        $this->events($local);
        $this->kilnFirings($local);
        $this->groupTrainings($local);
        $this->plannedTrainings($local);
        $this->forgottenFobs($local);
    }

    // A member who has a fob forgets it at home now and then (forgot_fob_per_week across the
    // lab): someone lets them in, and they cannot start a tool with a gatekeeper device.
    private function forgottenFobs(CarbonImmutable $local): void
    {
        $midnight = $local->startOfDay()->getTimestamp();
        $perDay = $this->s['simulation']['forgot_fob_per_week'] / 7;
        for ($n = (int) floor($perDay) + ($this->rng->chance($perDay - floor($perDay)) ? 1 : 0); $n > 0; $n--) {
            $candidates = [];
            foreach ($this->visits as $i => $v) {
                $p = $this->people[$v['p']];
                if ($v['start'] >= $midnight && $p->keyId !== null && ! isset($this->arranged[$p->id])
                    && $v['events'][0][2] !== null && empty($v['forgot'])) {
                    $candidates[] = $i;
                }
            }
            if (! $candidates) {
                return;
            }
            $i = $this->rng->pick($candidates);
            $v = &$this->visits[$i];
            $v['forgot'] = true;
            $v['events'] = array_values(array_filter($v['events'], fn ($e) => ! in_array($e[1], ['swipe', 'tool'])));
            $v['events'][0] = [$v['events'][0][0], 'arrive', null, false, ['forgot' => true]];
            unset($v);
        }
    }

    /** @var array<string, list<array{int, string}>> date => [person id, goal] follow-up visits */
    private array $followUps = [];

    /** @var array<int, true> people with an arranged visit today (an event or a planned session) */
    private array $arranged = [];

    private function comesToday(int $id, int $midnight): bool
    {
        foreach ($this->visits as $v) {
            if ($v['p'] === $id && $v['start'] >= $midnight) {
                return true;
            }
        }

        return false;
    }

    // An arranged visit: it takes the place of the member's ordinary visit that day, if any.
    private function arrange(array $visit, int $midnight): void
    {
        $id = $visit['p'];
        $this->visits = array_values(array_filter($this->visits, fn ($v) => $v['p'] !== $id || $v['start'] < $midnight));
        $this->visits[] = $visit;
        $this->arranged[$id] = true;
    }

    // Tuesday open night. In the first years most founders come every week to interview; later
    // the members who made Tuesdays their thing (the regulars) do the interviewing, and a
    // founder just hosts. Everyone already coming in that evening stays as they are.
    private function openNight(CarbonImmutable $local): void
    {
        $t = $this->s['simulation']['tuesday'];
        $evening = $local->setTimeFromTimeString($this->s['simulation']['interview_from'])->getTimestamp();
        $here = [];
        foreach ($this->visits as $v) {
            if ($v['start'] <= $evening + 1800 && $v['end'] >= $evening + 3600) {
                $here[$v['p']] = true;
            }
        }
        $founderChance = self::byYear($t['founder_chance_by_year'], $local->year);
        $hosts = [];
        foreach ($this->people as $p) {
            if ($p->status !== 'active' || isset($here[$p->id]) || $p->admittedOn === null || $p->admittedOn >= $local->toDateString() || $p->keyId === null) {
                continue;
            }
            $tenure = (strtotime($local->toDateString()) - strtotime($p->admittedOn)) / 86400;
            $comes = $p->founder ? $this->rng->chance($founderChance)
                : ($p->tuesdayRegular && $tenure >= $t['regular_after_days'] && $this->rng->chance($t['regular_chance']));
            if ($comes) {
                $this->visits[] = $this->eveningVisit($p, $local);
                $here[$p->id] = true;
            }
            if ($p->founder) {
                $hosts[] = $p->id;
            }
        }
        // a founder always hosts
        if ($hosts && ! array_filter(array_keys($here), fn ($id) => $this->people[$id]->founder)) {
            $this->visits[] = $this->eveningVisit($this->people[$this->rng->pick($hosts)], $local);
        }
    }

    private function eveningVisit(Person $p, CarbonImmutable $local): array
    {
        $start = $local->setTime(18, 30)->getTimestamp() + $this->rng->int(0, 50 * 60);

        return $this->makeVisit($p, $local, $start, $this->rng->int(150, 240) / 60, 'open_night');
    }

    // The value for the year from a table by year: the latest listed year at or before it.
    private static function byYear(array $table, int $year): float
    {
        ksort($table);
        $value = reset($table);
        foreach ($table as $y => $v) {
            if ($y <= $year) {
                $value = $v;
            }
        }

        return (float) $value;
    }

    private function visitChance(Person $p, CarbonImmutable $local): float
    {
        $sim = $this->s['simulation'];
        $dow = self::DOWS[$local->dayOfWeekIso - 1];
        if ($p->business) {
            // their weekly hours, spread over weekdays, in visits of business_visit_hours
            return $local->isWeekday() ? min(0.95, $p->businessHours / 5 / $sim['business_visit_hours']['p50']) : 0.03;
        }
        $keen = $p->founder ? max($p->keenness, 40) : $p->keenness;
        $years = $p->admittedOn ? (strtotime($local->toDateString()) - strtotime($p->admittedOn)) / 31557600 : 0;
        $rate = $keen * $sim['keenness_scale'] / 365
            * $this->s['visits']['weekday'][$dow] * 7
            * ($dow === $sim['interview_weekday'] ? $sim['tuesday']['ordinary_visit_scale'] : 1)
            * $this->s['visits']['seasonality'][$local->month]
            * ($p->founder ? 1 : 0.5 ** ($years / $p->halfLifeYears))
            * ($years * 365.25 < $sim['new_member_days'] ? $sim['new_member_boost'] : 1)
            * ($p->km > $sim['keen_within_km'] ? $sim['keen_within_km'] / $p->km : 1)
            * $this->mood($p, $local);

        return min(0.95, $rate);
    }

    // How keen the member is to come in at the moment (this month's burst, how far they live, how
    // long they have been a member) against a typical member: 1 for a typical member, 0 for one
    // who has stopped coming, at most 3. Arranged visits (events, planned trainings) go mostly to
    // members who are coming in anyway, so they do not add visits from members who never come.
    private function activity(Person $p, CarbonImmutable $local): float
    {
        if (! isset($this->activityToday[$p->id])) {
            $typical = $this->s['visits']['days_per_year']['p50'] * $this->s['simulation']['keenness_scale'] / 365;
            $this->activityToday[$p->id] = $p->business ? 1.0 : min(3.0, $this->visitChance($p, $local)
                / $this->s['visits']['weekday'][self::DOWS[$local->dayOfWeekIso - 1]] / 7 / max(1e-6, $typical));
        }

        return $this->activityToday[$p->id];
    }

    private array $activityToday = [];

    // This month's burst factor for the person: lognormal with average 1.
    private function mood(Person $p, CarbonImmutable $local): float
    {
        $spread = $this->s['simulation']['mood_spread'];
        if ($spread <= 0) {
            return 1.0;
        }
        $r = Rng::for($this->traitSeed, 'mood', $p->id, $local->format('Y-m'));
        $z = sqrt(-2 * log(max(1e-12, $r->float()))) * cos(2 * M_PI * $r->float());

        return exp($spread * $z - $spread * $spread / 2);
    }

    // One visit: when they arrive, why (the goal, picked on arrival unless given), how long they
    // stay and what they swipe. $label names an arranged visit's purpose in the log instead of the
    // goal's own label (an event).
    private function makeVisit(Person $p, CarbonImmutable $local, ?int $startTs, ?float $hours = null, ?string $goal = null, ?string $label = null): array
    {
        $sim = $this->s['simulation'];
        if ($startTs === null) {
            if ($p->business && $local->isWeekday()) {
                $hour = $this->rng->int(8, 9);
            } else {
                $hour = max(0, min(23, (int) $this->rng->weighted($this->s['visits']['arrival_hour']) + $p->arrivalBias));
            }
            $startTs = $local->startOfDay()->setTime($hour, $this->rng->int(0, 59), $this->rng->int(0, 59))->getTimestamp();
        }
        $arrival = $local->setTimestamp($startTs);
        $goal ??= $this->pickGoal($p, $arrival);
        $g = $sim['goals'][$goal];
        $hours ??= $this->goalHours($g);
        $end = $startTs + max(5 * 60, (int) ($hours * 3600));
        $summer = $local->month >= 4 && $local->month <= 10;
        $bikeDoor = $this->doorByName['Members Entrance 3 - Blacksmithing Door'] ?? null;
        if (isset($g['door'], $this->doorByName[$g['door']])) {
            $door = $this->doorByName[$g['door']];
            $bike = false;
        } elseif ($bikeDoor && $p->km <= $sim['bike_within_km'] && $this->rng->chance($sim['bike_chance'][$summer ? 'summer' : 'winter'])) {
            $door = $bikeDoor;
            $bike = true;
        } else {
            $door = $this->pickDoor();
            $bike = false;
        }
        $events = [[$startTs, 'arrive', $door, $bike]];
        $fd = $sim['front_door'];
        if ($p->keyId === null || ! empty($g['front_door'])
            || (self::DOWS[$arrival->dayOfWeekIso - 1] === $fd['weekday'] && $arrival->format('H:i') >= $fd['from']
                && $arrival->format('H:i') < $fd['until'] && $this->rng->chance($fd['share']))) {
            $events[0] = [$startTs, 'arrive', null, false, ['front' => true]];
        }
        if ($p->keyId !== null) {
            $swipes = (int) $this->rng->weighted($this->s['visits']['swipes_per_day']);
            for ($i = 1; $i < $swipes; $i++) {
                $events[] = [$this->rng->int($startTs + 60, max($startTs + 60, $end - 60)), 'swipe', $this->pickDoor(), false];
            }
            [$lo, $hi] = $g['in_out'] ?? [0, 0];
            for ($i = $this->rng->int($lo, $hi); $i > 0; $i--) {
                $events[] = [$this->rng->int($startTs + 60, max($startTs + 60, $end - 60)), 'swipe', $this->pickDoor(), true];
            }
            $tools = $this->goalTools($p, $g);
            [$lo, $hi] = $g['sessions'] ?? [0, 0];
            $sessions = $tools ? $this->rng->int($lo, $hi) : 0;
            for ($i = 0; $i < $sessions; $i++) {
                $events[] = [$this->rng->int(min($startTs + 300, $end - 60), max($startTs + 300, $end - 600)), 'tool', $this->rng->pick($tools), true];
            }
            // refused tool swipes: deny_share of all tool swipes
            $deny = $this->s['tools']['deny_share'];
            if ($sessions && $this->rng->chance(min(1, $deny / (1 - $deny) * $sessions))) {
                $untrained = array_values(array_filter(array_keys($this->gatekeepers),
                    fn ($id) => $this->isDeviceTool($id) && ! isset($p->trained[$id])));
                if ($untrained) {
                    $events[] = [$this->rng->int($startTs + 60, max($startTs + 60, $end - 60)), 'tool', $this->rng->pick($untrained), false];
                }
            }
        }
        $events[] = [$end, 'leave', null, false];
        usort($events, fn ($a, $b) => $a[0] <=> $b[0]);
        if (isset($g['follow_up']) && $this->rng->chance($g['follow_up']['chance'])) {
            $this->followUps[$local->addDays($g['follow_up']['after_days'])->toDateString()][] = [$p->id, $g['follow_up']['goal']];
        }

        return ['p' => $p->id, 'start' => $startTs, 'end' => $end, 'events' => $events, 'goal' => $label ?? $g['label']];
    }

    // The goal of a visit, among the goals open to the member when they arrive, by weight.
    private function pickGoal(Person $p, CarbonImmutable $at): string
    {
        $dow = self::DOWS[$at->dayOfWeekIso - 1];
        $weights = [];
        foreach ($this->s['simulation']['goals'] as $key => $g) {
            if (! empty($g['arranged']) || $g['weight'] <= 0
                || (! empty($g['business']) && ! $p->business)
                || (isset($g['days']) && ! in_array($dow, $g['days']))
                || (isset($g['months']) && ! in_array($at->month, $g['months']))
                || (isset($g['hours']) && ($at->hour < $g['hours'][0] || $at->hour >= $g['hours'][1]))
                || (isset($g['needs']) && ! array_filter($this->ids($g['needs']), fn ($id) => isset($p->trained[$id])))
                || (isset($g['teams']) && ! array_filter($g['teams'], fn ($t) => isset($this->teamByName[$t], $p->teams[$this->teamByName[$t]])))
                || (! empty($g['team_tools']) && ! $this->teamToolsOf($p))) {
                continue;
            }
            $weights[$key] = $g['weight'] * ($g['day_weight'][$dow] ?? 1);
        }

        return $weights ? (string) $this->rng->weighted($weights) : 'bench_project';
    }

    private function goalHours(array $g): float
    {
        $length = $g['length'];
        if (is_string($length)) {
            $length = $this->s['simulation'][$length];
        }
        if (isset($length['p50'])) {
            return $this->rng->fromPercentiles($length);
        }

        return $length[0] + $this->rng->float() * ($length[1] - $length[0]);
    }

    // The tools a visit for this goal may swipe: the ones it names that the member is trained on
    // and that have a device.
    private function goalTools(Person $p, array $g): array
    {
        if (($g['tools'] ?? null) === 'any') {
            $ids = array_keys($p->trained);
        } elseif (! empty($g['team_tools'])) {
            $ids = $this->teamToolsOf($p);
        } else {
            $ids = $this->ids($g['needs'] ?? []);
        }

        return array_values(array_filter($ids, fn ($id) => isset($p->trained[$id]) && $this->isDeviceTool($id)));
    }

    // The tools of the teams the member is on (other than the board).
    private function teamToolsOf(Person $p): array
    {
        $ids = [];
        foreach ($this->gatekeepers as $id => $gk) {
            if ($gk['type'] === 'lockout' && $gk['enabled'] && isset($p->teams[$gk['team_id']]) && $gk['team_id'] !== $this->boardTeam) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /** Gatekeeper ids for names (names not in this database are skipped). */
    private function ids(array $names): array
    {
        return array_values(array_filter(array_map(fn ($n) => $this->gkByName[$n] ?? null, $names), fn ($id) => $id !== null));
    }

    // ---- planned gatherings and sessions ---------------------------------------------------

    // Events (config simulation.events) on their days: the board meeting, the weekly pottery and
    // textiles nights, the monthly weekend workshop, the cleanup days.
    private function events(CarbonImmutable $local): void
    {
        $date = $local->toDateString();
        $dow = self::DOWS[$local->dayOfWeekIso - 1];
        $midnight = $local->startOfDay()->getTimestamp();
        $members = array_values(array_filter($this->people, fn ($p) => $p->status === 'active' && $p->admittedOn !== null && $p->admittedOn < $date && $p->keyId !== null));
        foreach ($this->s['simulation']['events'] ?? [] as $key => $ev) {
            if ($ev['weekday'] !== $dow || (isset($ev['nth']) && (int) ceil($local->day / 7) !== $ev['nth'])
                || (isset($ev['months']) && ! in_array($local->month, $ev['months']))) {
                continue;
            }
            $free = array_values(array_filter($members, fn ($p) => ! isset($this->arranged[$p->id])));
            $label = $ev['label'];
            $host = null;
            $tool = null;
            if (isset($ev['guests'])) {
                // all directors, and some team leads and trainers
                $people = array_values(array_filter($free, fn ($p) => in_array($p->id, $this->board)));
                $leads = array_values(array_filter($free, fn ($p) => ! in_array($p->id, $this->board)
                    && ($p->trains || in_array('lead', $p->teams))));
                $guests = array_slice($this->rng->shuffle($leads), 0, $this->rng->int(...$ev['guests']));
                $note = ucfirst($label).': '.count($people).' directors, with '.count($guests).' team leads and trainers';
                $people = array_merge($people, $guests);
                $chair = array_values(array_filter($people, fn ($p) => $p->id === $this->chair));
                $host = $chair[0] ?? ($people[0] ?? null);
            } elseif (isset($ev['attendees'])) {
                // led by a trainer, on one of their tools
                $trainers = array_values(array_filter($free, fn ($p) => (bool) $p->trains));
                if (! $trainers) {
                    continue;
                }
                $host = $this->rng->pick($trainers);
                $tool = $this->rng->pick(array_keys($host->trains));
                $label .= ' on the '.$this->gatekeepers[$tool]['name'];
                $weights = [];
                foreach ($free as $p) {
                    if ($p->id !== $host->id && ($w = $this->activity($p, $local)) > 0) {
                        $weights[$p->id] = $w;
                    }
                }
                $people = [$host];
                for ($n = $this->rng->int(...$ev['attendees']); $n > 0 && $weights; $n--) {
                    $id = (int) $this->rng->weighted($weights);
                    unset($weights[$id]);
                    $people[] = $this->people[$id];
                }
                $note = ucfirst($label).', led by '.$host->name.': '.(count($people) - 1).' members';
            } else {
                // hosted (the team's leads and some trainers), then invited members each decide
                // whether to come, up to the room's size
                $tools = $this->ids($ev['needs'] ?? []);
                $teams = array_filter(array_map(fn ($t) => $this->teamByName[$t] ?? null, $ev['teams'] ?? []));
                $hosts = isset($ev['hosts']) ? $this->eventHosts($ev['hosts'], $tools, $free) : [];
                if (isset($ev['hosts']) && ! $hosts) {
                    continue;
                }
                $people = [];
                foreach ($free as $p) {
                    $invited = (! $tools && ! $teams) || array_intersect($tools, array_keys($p->trained)) || array_intersect($teams, array_keys($p->teams));
                    if (! isset($hosts[$p->id]) && $invited && $this->rng->chance($ev['chance'] * $this->activity($p, $local))) {
                        $people[] = $p;
                    }
                }
                if (isset($ev['max'])) {
                    $people = array_slice($this->rng->shuffle($people), 0, max(0, $ev['max'] - count($hosts)));
                }
                $note = ucfirst($label).($hosts ? ', hosted by '.self::names(array_values($hosts)).': '.count($people).' more members' : ': '.count($people).' members');
                $people = array_merge(array_values($hosts), $people);
            }
            if (! $people) {
                continue;
            }
            $host ??= $people[0];
            $from = $local->setTimeFromTimeString($ev['from'])->getTimestamp();
            $until = $local->setTimeFromTimeString($ev['until'])->getTimestamp();
            foreach ($people as $p) {
                $arrive = $from + $this->rng->int($p === $host ? -30 * 60 : -15 * 60, $p === $host ? -10 * 60 : 20 * 60);
                $leave = $until + $this->rng->int($p === $host ? 0 : -30 * 60, 20 * 60);
                $visit = $this->makeVisit($p, $local, $arrive, ($leave - $arrive) / 3600, 'event', 'come to '.$label);
                if ($p === $host) {
                    $visit['events'][] = [$from, 'note', null, false, ['text' => $note]];
                    if ($tool !== null && $this->isDeviceTool($tool) && $p->keyId !== null) {
                        $visit['events'][] = [$from + $this->rng->int(10, 40) * 60, 'tool', $tool, true];
                    }
                    usort($visit['events'], fn ($a, $b) => $a[0] <=> $b[0]);
                }
                $this->arrange($visit, $midnight);
            }
        }
    }

    /**
     * The hosts of an event: the leads of a team, each likely to come, and at least
     * $h['trainers'] trainers of the event's tools (fewer if not enough are free). With no
     * trainer among them, none: the event does not happen. A trainer comes first.
     *
     * @return array<int, Person> by id
     */
    private function eventHosts(array $h, array $tools, array $free): array
    {
        $team = $this->teamByName[$h['leads_of'] ?? ''] ?? null;
        $trains = fn ($p) => (bool) array_intersect($tools, array_keys($p->trains));
        $hosts = [];
        foreach ($free as $p) {
            if ($team !== null && ($p->teams[$team] ?? null) === 'lead' && $this->rng->chance($h['lead_chance'] ?? 1)) {
                $hosts[$p->id] = $p;
            }
        }
        $more = array_values(array_filter($free, fn ($p) => $trains($p) && ! isset($hosts[$p->id])));
        $need = ($h['trainers'] ?? 0) - count(array_filter($hosts, $trains));
        foreach (array_slice($this->rng->shuffle($more), 0, max(0, $need)) as $p) {
            $hosts[$p->id] = $p;
        }
        if (! array_filter($hosts, $trains)) {
            return [];
        }
        uasort($hosts, fn ($a, $b) => $trains($b) <=> $trains($a));

        return $hosts;
    }

    /** @var array<string, int> date => id of the member who loaded the kiln, to be unloaded that day */
    private array $kilnUnloads = [];

    // Kiln firings (simulation.kiln): every other Friday a member trained on the kiln loads it
    // and starts the firing in the evening; two days later another unloads it.
    private function kilnFirings(CarbonImmutable $local): void
    {
        $k = $this->s['simulation']['kiln'] ?? null;
        $g = $k ? ($this->gkByName[$k['tool']] ?? null) : null;
        if ($g === null) {
            return;
        }
        $date = $local->toDateString();
        $midnight = $local->startOfDay()->getTimestamp();
        $free = fn ($p) => $p->status === 'active' && isset($p->trained[$g]) && ! isset($this->arranged[$p->id])
            && $p->admittedOn !== null && $p->admittedOn < $date;
        $pick = function (array $who) use ($local) {
            $weights = [];
            foreach ($who as $p) {
                $weights[$p->id] = max(0.05, $this->activity($p, $local));
            }

            return $this->people[(int) $this->rng->weighted($weights)];
        };

        if (isset($this->kilnUnloads[$date])) {
            $loader = $this->kilnUnloads[$date];
            unset($this->kilnUnloads[$date]);
            $who = array_values(array_filter($this->people, fn ($p) => $p->id !== $loader && $free($p)));
            if (! $who && $free($this->people[$loader])) {
                $who = [$this->people[$loader]];
            }
            if ($who) {
                [$a, $b] = $k['unload_arrive'];
                $start = $this->rng->int($local->setTimeFromTimeString($a)->getTimestamp(), $local->setTimeFromTimeString($b)->getTimestamp());
                $this->arrange($this->makeVisit($pick($who), $local, $start, null, 'kiln_unload'), $midnight);
            } else {
                // no one free: the kiln stays loaded until the next day
                $this->kilnUnloads[$local->addDay()->toDateString()] = $loader;
            }
        }

        $weeks = intdiv((int) round(CarbonImmutable::parse($k['first_friday'], $local->getTimezone())->diffInDays($local->startOfDay(), false)), 7);
        // (not while the last firing is still waiting to be unloaded)
        if (self::DOWS[$local->dayOfWeekIso - 1] !== $k['weekday'] || $weeks < 0 || $weeks % $k['every_weeks'] !== 0 || $this->kilnUnloads) {
            return;
        }
        $who = array_values(array_filter($this->people, $free));
        if (! $who) {
            return;
        }
        $p = $pick($who);
        [$a, $b] = $k['load_arrive'];
        $arrive = $this->rng->int($local->setTimeFromTimeString($a)->getTimestamp(), $local->setTimeFromTimeString($b)->getTimestamp());
        $fire = $local->setTimeFromTimeString($k['start'])->getTimestamp() + $this->rng->int(-10, 10) * 60;
        $visit = $this->makeVisit($p, $local, $arrive, ($fire + $this->rng->int(10, 30) * 60 - $arrive) / 3600, 'kiln_load');
        $visit['events'][] = [$fire, 'note', null, false, ['text' => "{$p->name} starts a kiln firing of about {$k['hours']} hours, "
            .'timed for the cheaper overnight and weekend electricity']];
        if ($this->isDeviceTool($g) && $p->keyId !== null) {
            $visit['events'][] = [$fire - 60, 'tool', $g, true];
        }
        usort($visit['events'], fn ($a, $b) => $a[0] <=> $b[0]);
        $this->arrange($visit, $midnight);
        $this->kilnUnloads[$local->addDays($k['unload_after_days'])->toDateString()] = $p->id;
    }

    // Weekly group trainings (simulation.group_training), once the lab is big enough.
    private function groupTrainings(CarbonImmutable $local): void
    {
        $date = $local->toDateString();
        $dow = self::DOWS[$local->dayOfWeekIso - 1];
        $sim = $this->s['simulation'];
        $active = null;
        foreach ($sim['group_training'] ?? [] as $name => $gt) {
            $tools = $this->ids($gt['tools']);
            if ($gt['weekday'] !== $dow || ! $tools) {
                continue;
            }
            $active ??= count(array_filter($this->people, fn ($p) => $p->status === 'active'));
            if ($active < $gt['from_active_members']) {
                continue;
            }
            $trainers = array_values(array_filter($this->people, fn ($p) => $p->status === 'active' && ! isset($this->arranged[$p->id])
                && array_intersect($tools, array_keys($p->trains))));
            if (! $trainers) {
                continue;
            }
            $lead = $this->rng->pick($trainers);
            $weights = [];
            foreach ($this->people as $p) {
                if ($p->status === 'active' && $p->admittedOn !== null && $p->admittedOn < $date && $p !== $lead && $p->keyId !== null
                    && ! isset($this->arranged[$p->id]) && ! isset($p->trained[$tools[0]]) && ! isset($p->pending[$tools[0]])
                    && count($p->trained) + count($p->pending) < $p->wantsTools) {
                    $new = (strtotime($date) - strtotime($p->admittedOn)) / 86400 < 180;
                    $weights[$p->id] = ($new ? $sim['group_training_new_member_weight'] : 1) * max(0.05, $this->activity($p, $local));
                }
            }
            $trainees = [];
            for ($n = $this->rng->int(...$gt['size']); $n > 0 && $weights; $n--) {
                $id = (int) $this->rng->weighted($weights);
                unset($weights[$id]);
                $trainees[] = $this->people[$id];
            }
            if (! $trainees) {
                continue;
            }
            $start = $local->setTimeFromTimeString($gt['at'])->getTimestamp();
            $this->session($local, $lead, $trainees, $tools, $start, $gt['minutes'], 'group',
                "Group training on the $name: {$lead->name} trains ".self::names($trainees));
        }
    }

    // Planned one-to-one sessions due today (asked for on an earlier day, see encounters()): a
    // trainer of the tool, any of them at random, trains the member ('planned'), or mentors a
    // member who asked to become a trainer ('mentor'). If the member has left, is already
    // trained, or no trainer is free, it does not happen.
    private function plannedTrainings(CarbonImmutable $local): void
    {
        $date = $local->toDateString();
        $pt = $this->s['simulation']['planned_training'];
        $due = $this->plannedSessions[$date] ?? [];
        unset($this->plannedSessions[$date]);
        foreach ($due as [$kind, $id, $g]) {
            $p = $this->people[$id];
            unset($p->pending[$g]);
            if ($kind === 'mentor') {
                $this->pendingTrainers[$g] = max(0, ($this->pendingTrainers[$g] ?? 0) - 1);
            }
            $trainers = array_values(array_filter(array_keys($this->people), fn ($t) => $t !== $id && ! isset($this->arranged[$t])
                && isset($this->people[$t]->trains[$g]) && $this->people[$t]->status === 'active'));
            if ($p->status !== 'active' || isset($this->arranged[$id]) || ! $trainers
                || ($kind === 'planned' ? isset($p->trained[$g]) : isset($p->trains[$g]) || ! isset($p->trained[$g]))) {
                continue;
            }
            $trainer = $this->people[$this->rng->pick($trainers)];
            [$a, $b] = $pt[$local->isWeekend() ? 'weekend_start' : 'weekday_start'];
            $start = $this->rng->int($local->setTimeFromTimeString($a)->getTimestamp(), $local->setTimeFromTimeString($b)->getTimestamp());
            $tool = $this->gatekeepers[$g]['name'];
            $this->session($local, $trainer, [$p], [$g], $start, $this->rng->int(...$pt['minutes']), $kind, $kind === 'mentor'
                ? "Planned mentoring: {$trainer->name} meets {$p->name}, who asked to become a trainer on the $tool (arranged on Slack)"
                : "Planned training: {$trainer->name} meets {$p->name} to train them on the $tool (arranged on Slack)");
        }
    }

    /** @var array<string, list<array{string, int, int}>> date => [kind, person id, gatekeeper id] */
    private array $plannedSessions = [];

    /** @var array<int, int> gatekeeper id => planned mentoring sessions not yet held */
    private array $pendingTrainers = [];

    // A member asks on Slack for a session on a later day (planned_training.days_ahead).
    private function ask(CarbonImmutable $at, Person $p, int $g, string $kind): void
    {
        [$lo, $hi] = $this->s['simulation']['planned_training']['days_ahead'];
        $on = $at->startOfDay()->addDays($this->rng->int($lo, $hi))->toDateString();
        $this->plannedSessions[$on][] = [$kind, $p->id, $g];
        $p->pending[$g] = true;
        $tool = $this->gatekeepers[$g]['name'];
        if ($kind === 'mentor') {
            $this->pendingTrainers[$g] = ($this->pendingTrainers[$g] ?? 0) + 1;
            $this->say($at, "{$p->name} asks on Slack to become a trainer on the $tool; a trainer will mentor them on $on");
        } else {
            $this->say($at, "{$p->name} asks on Slack to be trained on the $tool; a trainer volunteers for $on");
        }
    }

    // A planned session from $startTs: the trainer comes in first and the trainees within 30
    // minutes of them; once all are in, the trainer starts the tool. After $minutes, each trainee
    // is authorized on every tool and tests their key fob on each ('planned', 'group'), or
    // becomes a trainer ('mentor', after using the tool under the trainer's eye).
    private function session(CarbonImmutable $local, Person $lead, array $trainees, array $tools, int $startTs, int $minutes, string $kind, string $note): void
    {
        $midnight = $local->startOfDay()->getTimestamp();
        $leadIn = $startTs - $this->rng->int(5, 20) * 60;
        $ins = [];
        foreach ($trainees as $t) {
            $ins[$t->id] = $leadIn + $this->rng->int(0, 30) * 60;
        }
        $begin = max($ins) + $this->rng->int(1, 5) * 60;
        $done = $begin + max(30, $minutes) * 60;
        $device = array_values(array_filter($tools, fn ($g) => $this->isDeviceTool($g)));

        $goal = $kind === 'mentor' ? 'mentor a new trainer' : ($kind === 'group' ? 'teach a group training' : 'teach a planned training');
        $visit = $this->makeVisit($lead, $local, $leadIn, ($done + $this->rng->int(5, 30) * 60 - $leadIn) / 3600, 'event', $goal);
        $visit['events'][] = [$begin, 'note', null, false, ['text' => $note]];
        if ($device && $kind !== 'mentor' && isset($lead->trained[$device[0]]) && $lead->keyId !== null) {
            $visit['events'][] = [$begin + 60, 'tool', $device[0], true];
        }
        usort($visit['events'], fn ($a, $b) => $a[0] <=> $b[0]);
        $this->arrange($visit, $midnight);

        foreach ($trainees as $t) {
            $goal = $kind === 'mentor' ? 'become a trainer' : 'get trained on the '.$this->gatekeepers[$tools[0]]['name'];
            $visit = $this->makeVisit($t, $local, $ins[$t->id], ($done + $this->rng->int(10, 90) * 60 - $ins[$t->id]) / 3600, 'event', $goal);
            if ($kind === 'mentor') {
                if ($device && $t->keyId !== null) {
                    $visit['events'][] = [$begin + 300, 'tool', $device[0], true];
                }
                $visit['events'][] = [$done, 'mentor', $tools[0], false, ['by' => $lead->id]];
            } else {
                foreach ($tools as $i => $g) {
                    $visit['events'][] = [$done + $i * 60, 'authorize', $g, false, ['by' => $lead->id, 'kind' => $kind]];
                    if ($this->isDeviceTool($g) && $t->keyId !== null) {
                        $visit['events'][] = [$done + $i * 60 + $this->rng->int(30, 180), 'tool', $g, true, ['test' => true]];
                    }
                }
            }
            usort($visit['events'], fn ($a, $b) => $a[0] <=> $b[0]);
            $this->arrange($visit, $midnight);
        }
    }

    private static function names(array $people): string
    {
        $names = array_map(fn ($p) => $p->name, $people);
        $last = array_pop($names);

        return $names ? implode(', ', $names).' and '.$last : $last;
    }

    private function pickDoor(): int
    {
        $weights = [];
        foreach ($this->s['visits']['door_split'] as $name => $w) {
            if (isset($this->doorByName[$name])) {
                $weights[$this->doorByName[$name]] = $w;
            }
        }

        return $weights ? (int) $this->rng->weighted($weights) : (int) reset($this->doorByName);
    }

    private function isDeviceTool(int $g): bool
    {
        return isset($this->gatekeepers[$g]) && $this->gatekeepers[$g]['type'] === 'lockout'
            && $this->gatekeepers[$g]['device'] && $this->gatekeepers[$g]['enabled'];
    }

    private function hour(CarbonImmutable $local): void
    {
        $from = $local->getTimestamp();
        $until = $from + 3600;
        $date = $local->toDateString();
        if ($local->hour === 1) {
            $this->nightly($local);
        }
        usort($this->tasks, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        while ($this->tasks && $this->tasks[0][0] < $until) {
            [$ts, , $task] = array_shift($this->tasks);
            $task($local->setTimestamp($ts));
        }
        if ($local->hour === 19) {
            $o = $this->s['simulation']['orientation'];
            $tuesday = self::DOWS[$local->dayOfWeekIso - 1] === $this->s['simulation']['interview_weekday'];
            foreach ($this->people as $p) {
                if ($p->status === 'applicant' && $p->joinOn === $date) {
                    $this->join($p, $local->setTime(19, $this->rng->int(10, 39)));
                } elseif ($tuesday && $p->status === 'active' && $p->keyId === null && ! $p->founder && $p->admittedOn !== null
                    && $p->admittedOn < $date && (strtotime($date) - strtotime($p->admittedOn)) / 86400 <= $o['late_within_days']
                    && $this->rng->chance($o['late_chance_per_tuesday'])) {
                    $this->orient($p, $local->setTime(19, $this->rng->int(10, 39)), true);
                }
            }
        }
        foreach ($this->interviewsToday as $ts) {
            if ($ts >= $from && $ts < $until) {
                $this->interview($local->setTimestamp($ts));
            }
        }
        if ($local->hour === 20) {
            foreach ($this->people as $p) {
                if ($p->status === 'applicant' && $p->decisionOn === $date) {
                    $this->decision($p, $local->setTime(20, $this->rng->int(0, 59)));
                }
            }
        }
        // what happens during visits this hour, in time order
        $events = [];
        foreach ($this->visits as $i => $v) {
            foreach ($v['events'] as $j => $e) {
                if ($e[0] >= $from && $e[0] < $until) {
                    $events[] = [$e[0], $i, $j];
                }
            }
        }
        usort($events, fn ($a, $b) => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);
        foreach ($events as [$ts, $i, $j]) {
            $this->visitEvent($this->visits[$i], $this->visits[$i]['events'][$j], $local->setTimestamp($ts));
        }
        $this->encounters($local, $from, $until);
    }

    private function visitEvent(array $visit, array $e, CarbonImmutable $at): void
    {
        $p = $this->people[$visit['p']];
        if ($p->status !== 'active') {
            return;
        }
        [$ts, $kind, $gk, $flag] = $e;
        $data = $e[4] ?? [];
        $goal = $visit['goal'];
        switch ($kind) {
            case 'arrive':
                $p->lastVisitOn = $at->toDateString();
                if (! empty($data['front'])) {
                    $this->say($at, "{$p->name} arrives through the Front Door, open for the evening, to $goal");
                } elseif (! empty($data['forgot'])) {
                    $this->say($at, "{$p->name} comes in with another member to $goal (they left their key fob at home)");
                } elseif ($p->keyId === null) {
                    $this->say($at, "{$p->name} comes in with another member to $goal (they have no key fob)");
                } else {
                    $this->doorSwipe($p, $gk, $at);
                    $this->say($at, "{$p->name} arrives".($flag ? ' by bike' : '')." through the {$this->gatekeepers[$gk]['name']} to $goal");
                }
                $this->maybeJoinTeam($p, $at);
                break;
            case 'swipe':
                $this->doorSwipe($p, $gk, $at);
                $this->say($at, $flag ? "{$p->name} carries a load in through the {$this->gatekeepers[$gk]['name']}"
                    : "{$p->name} steps out and back in through the {$this->gatekeepers[$gk]['name']}");
                break;
            case 'note':
                $this->say($at, $data['text']);
                break;
            case 'authorize':
                $by = $this->people[$data['by']];
                if (isset($p->trained[$gk]) || $by->status !== 'active') {
                    break;
                }
                $today = $at->toDateString();
                $this->writer->at($at);
                $this->writer->actor($by->id);
                $this->writer->authorize($p->id, $gk);
                $p->trained[$gk] = $today;
                $p->firstTrainedOn ??= $today;
                $this->trainingsBy[$data['kind']]++;
                $this->say($at, "{$by->name} authorizes {$p->name} on the {$this->gatekeepers[$gk]['name']}");
                break;
            case 'mentor':
                $by = $this->people[$data['by']];
                if (! isset($p->trains[$gk]) && $by->status === 'active'
                    && ($this->trainerCounts()[$gk] ?? 0) < $this->s['simulation']['max_trainers_per_tool']) {
                    $this->makeTrainer($p, $gk, $at, 'mentored by '.$by->name.' at a planned session');
                    $this->newTrainersBy['planned']++;
                }
                break;
            case 'tool':
                if ($flag && isset($p->trained[$gk])) {
                    $this->toolSwipe($p, $gk, $at, true);
                    $this->say($at, ! empty($data['test']) ? "{$p->name} tests their key fob on the {$this->gatekeepers[$gk]['name']}"
                        : "{$p->name} starts the {$this->gatekeepers[$gk]['name']}");
                } elseif (! isset($p->trained[$gk])) {
                    $this->toolSwipe($p, $gk, $at, false);
                    $this->say($at, "{$p->name} is refused at the {$this->gatekeepers[$gk]['name']} (not trained)");
                }
                break;
            case 'leave':
                $this->say($at, "{$p->name} leaves");
                break;
        }
    }

    private function doorSwipe(Person $p, int $door, CarbonImmutable $at): void
    {
        if ($this->rng->chance($this->s['visits']['deny_share'])) {
            $this->writer->swipe($this->swipeRow($p, $door, $at->subMinute(), false, 0));
            $this->say($at->subMinute(), "{$p->name}'s key fob is refused at the {$this->gatekeepers[$door]['name']}; tries again");
        }
        $this->writer->swipe($this->swipeRow($p, $door, $at, true, 0));
        $this->doorSwipes[$door] = ($this->doorSwipes[$door] ?? 0) + 1;
        // a visit day as the real statistics count one: a day with a door swipe
        $this->visitDays[$p->id][$at->format('Y-m')][$at->format('d')] = true;
    }

    private function toolSwipe(Person $p, int $tool, CarbonImmutable $at, bool $allowed): void
    {
        $name = $this->gatekeepers[$tool]['name'];
        $seconds = $this->s['tools']['lock_out_after_seconds'][$name] ?? 2;
        $this->writer->swipe($this->swipeRow($p, $tool, $at, $allowed, $seconds));
        if ($allowed) {
            $this->toolSessions[$name][$at->format('Y-m')] = ($this->toolSessions[$name][$at->format('Y-m')] ?? 0) + 1;
            $this->toolSessionsDoor[isset($this->visitDays[$p->id][$at->format('Y-m')][$at->format('d')]) ? 'with' : 'without']++;
        }
    }

    // A record as the gatekeeper devices send it: lock_in and lock_out in lab time, created_at in
    // UTC; refused swipes have no lock times.
    private function swipeRow(Person $p, int $gk, CarbonImmutable $at, bool $allowed, int $seconds): array
    {
        $utc = $at->utc()->format('Y-m-d H:i:s');

        return ['gatekeeper_id' => $gk, 'rfid' => $p->keyRfid, 'result' => $allowed ? 'allow' : 'deny',
            'meta_data' => null, 'key_id' => $p->keyId ?? 0, 'user_id' => $p->id,
            'lock_in' => $allowed ? $at->format('Y-m-d H:i:s') : null,
            'lock_out' => $allowed ? $at->addSeconds($seconds)->format('Y-m-d H:i:s') : null,
            'created_at' => $utc, 'updated_at' => $utc];
    }

    // Trainers in the building train members who are not trained on their tools; a trained member
    // working alongside a trainer may become a trainer.
    private function encounters(CarbonImmutable $local, int $from, int $until): void
    {
        $sim = $this->s['simulation'];
        $present = [];
        foreach ($this->visits as $v) {
            if ($v['start'] < $until && $v['end'] > $from && $this->people[$v['p']]->status === 'active') {
                $present[$v['p']] = [max($v['start'], $from), min($v['end'], $until)];
            }
        }
        ksort($present);
        $today = $local->toDateString();
        $trainerCount = $this->trainerCounts();
        $caps = [];
        foreach ($sim['max_trained'] ?? [] as $name => $n) {
            if (isset($this->gkByName[$name])) {
                $caps[$this->gkByName[$name]] = $n;
            }
        }
        foreach ($present as $tid => $window) {
            $trainer = $this->people[$tid];
            if (! $trainer->trains) {
                continue;
            }
            $trained = false;
            foreach (array_keys($trainer->trains) as $g) {
                if (! isset($this->gatekeepers[$g])) {
                    continue;
                }
                foreach ($present as $cid => $w) {
                    $c = $this->people[$cid];
                    if ($cid === $tid || $c->keyId === null || isset($c->trained[$g]) || isset($c->pending[$g]) || count($c->trained) + count($c->pending) >= $c->wantsTools
                        || $c->admittedOn === $today                     // not on the night they pick up their fob
                        || (isset($caps[$g]) && $this->trainedOn($g) >= $caps[$g])) {
                        continue;
                    }
                    if (! $trained && $this->rng->chance($sim['training_chance_per_hour'])) {
                        $at = $local->setTimestamp($this->rng->int(max($window[0], $w[0]), max(max($window[0], $w[0]), min($window[1], $w[1]) - 1)));
                        $trained = true;
                        if ($this->rng->chance($sim['planned_training']['share'])) {
                            $this->ask($at, $c, $g, 'planned');

                            continue;
                        }
                        $this->writer->at($at);
                        $this->writer->actor($tid);
                        $this->writer->authorize($cid, $g);
                        $c->trained[$g] = $today;
                        $c->firstTrainedOn ??= $today;
                        $this->say($at, "{$trainer->name} trains {$c->name} on the {$this->gatekeepers[$g]['name']} (on the spot, while both are in)");
                        $this->trainingsBy['spontaneous']++;
                    }
                }
                if (($trainerCount[$g] ?? 0) + ($this->pendingTrainers[$g] ?? 0) >= $sim['max_trainers_per_tool']) {
                    continue;
                }
                foreach ($present as $cid => $w) {
                    $c = $this->people[$cid];
                    if ($cid === $tid || isset($c->trains[$g]) || ! isset($c->trained[$g]) || isset($c->pending[$g]) || $c->founder
                        || (strtotime($today) - strtotime($c->trained[$g])) / 86400 < $sim['training_days_before_trainer']) {
                        continue;
                    }
                    if ($this->rng->chance($sim['new_trainer_chance_per_hour'] * ($c->business ? $sim['business_volunteer_boost'] : 1))) {
                        $at = $local->setTimestamp($this->rng->int($from, $until - 1));
                        if ($this->rng->chance($sim['planned_training']['share'])) {
                            $this->ask($at, $c, $g, 'mentor');
                            break;
                        }
                        $this->makeTrainer($c, $g, $at, 'after working alongside '.$trainer->name);
                        $this->newTrainersBy['spontaneous']++;
                        $trainerCount[$g] = ($trainerCount[$g] ?? 0) + 1;
                        break;
                    }
                }
            }
        }
    }

    // Members (active, on hiatus or suspended) trained on a tool, or waiting for a planned training on it.
    private function trainedOn(int $g): int
    {
        return count(array_filter($this->people, fn ($p) => $p->isMember() && (isset($p->trained[$g]) || isset($p->pending[$g]))));
    }

    private function trainerCounts(): array
    {
        $count = [];
        foreach ($this->people as $p) {
            if ($p->isMember()) {
                foreach (array_keys($p->trains) as $g) {
                    $count[$g] = ($count[$g] ?? 0) + 1;
                }
            }
        }

        return $count;
    }

    private function makeTrainer(Person $c, int $g, CarbonImmutable $at, string $how): void
    {
        $team = (int) $this->gatekeepers[$g]['team_id'];
        $this->writer->at($at);
        $this->writer->actor($this->teamLead[$team] ?? $this->chair);
        $this->writer->addTeamAssignment($c->id, $team, $g, 'trainer', $this->chair);
        $c->trains[$g] = true;
        $c->onTeam = true;
        $c->teams[$team] ??= 'trainer';
        $role = $this->roles['Approved Trainers'] ?? null;
        if ($role && ! $this->hasRole($c->id, $role)) {
            $this->writer->actor($this->chair);
            $this->writer->addRole($c->id, $role);
            $this->rolesHeld[$c->id][$role] = true;
        }
        $this->say($at, "{$c->name} becomes a trainer on the {$this->gatekeepers[$g]['name']} ($how)");
    }

    private array $rolesHeld = [];

    private function hasRole(int $userId, int $roleId): bool
    {
        if (! isset($this->rolesHeld[$userId][$roleId]) && $this->writer instanceof DbWriter) {
            $this->rolesHeld[$userId][$roleId] = DB::table('user_roles')->where(['user_id' => $userId, 'role_id' => $roleId])->exists();
        }

        return $this->rolesHeld[$userId][$roleId] ?? false;
    }

    private function maybeJoinTeam(Person $p, CarbonImmutable $at): void
    {
        $sim = $this->s['simulation'];
        if ($p->onTeam || $p->founder
            || ! $this->rng->chance($sim['team_join_per_visit'] * ($p->business ? $sim['business_volunteer_boost'] : 1))) {
            return;
        }
        $roles = array_diff_key($this->s['teams']['role_weights'], ['trainer' => 0, 'lead' => 0]);
        $role = (string) $this->rng->weighted($roles);
        $toolTeams = array_values(array_filter(array_map(fn ($g) => (int) ($this->gatekeepers[$g]['team_id'] ?? 0), array_keys($p->trained)),
            fn ($t) => $t > 0 && $t !== $this->boardTeam && isset($this->teams[$t])));
        $others = array_values(array_filter(array_keys($this->teams), fn ($t) => $t !== $this->boardTeam));
        $team = $toolTeams && $this->rng->chance(0.7) ? $this->rng->pick($toolTeams) : $this->rng->pick($others);
        $lead = $this->teamLead[$team] ?? $this->chair;
        $this->writer->at($at->addMinutes(5));
        $this->writer->actor($lead);
        $this->writer->addTeamAssignment($p->id, $team, 0, $role, $lead);
        $p->onTeam = true;
        $p->teams[$team] = $role;
        $this->say($at->addMinutes(5), "{$p->name} joins the {$this->teams[$team]} as {$role}");
    }

    // ---- joining ---------------------------------------------------------------------------

    private function interview(CarbonImmutable $at): void
    {
        $date = $at->toDateString();
        $returning = null;
        if ($this->rng->chance($this->s['applications']['returning_share'])) {
            $candidates = array_values(array_filter($this->people, fn ($p) => ! $p->founder
                && in_array($p->status, ['inactive', 'inactive-abandoned', 'applicant-abandoned'])
                && $p->leftOn !== null && (strtotime($date) - strtotime($p->leftOn)) / 86400 > 180));
            $returning = $candidates ? $this->rng->pick($candidates) : null;
        }
        $id = $returning ? $returning->id : $this->writer->nextUserId();
        $faker = $this->faker ??= Factory::create('en_CA');
        $faker->seed(hexdec(substr(hash('sha256', $this->traitSeed.':name:'.$id), 0, 7)));
        $first = $returning ? explode(' ', $returning->name)[0] : $faker->firstName();
        $last = $returning ? substr($returning->name, strlen($first) + 1) : $faker->lastName();
        $email = $returning ? $returning->email : $this->uniqueEmail($first, $last);
        $address = $this->pickAddress();
        $pronouns = $this->pickPronouns($at);
        $interviewers = $this->pickInterviewers($at);

        $p = $returning ?? $this->newPerson($id, "$first $last", $email);
        $p->km = (float) $address[3];
        $p->status = 'applicant';
        $p->history[$date] = 'applicant';
        $p->interviewOn = $date;
        $p->joinOn = $p->abandonOn = null;
        $this->decide($p);
        $this->applications[] = $date;

        $user = ['first_name' => $first, 'last_name' => $last, 'first_preferred' => $first, 'last_preferred' => $last,
            'pronouns' => $pronouns, 'email' => $email, 'status' => 'applicant', 'date_applied' => $date,
            'phone' => '000-000-0000', 'address' => $address[0], 'city' => $address[1], 'province' => 'Ontario',
            'postal' => $address[2], 'password' => DbWriter::PASSWORD_HASHES[0], 'member_id' => $this->memberId()];
        $submission = ['form_id' => $this->form()['id'], 'form_name' => $this->form()['name'].' - '.$first.' '.$last,
            'special_form' => 'new_user_app', 'submitted_by' => $interviewers[0], 'submitter_ip' => '10.0.0.50',
            'submitter_agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36',
            'data' => json_encode($this->answers($faker, $user, $interviewers))];
        if ($this->writer instanceof DbWriter) {
            $this->writer->at($at);
            $this->writer->actor($interviewers[0]);
            $this->writer->createApplicant($id, $returning !== null, $user, $submission);
        } else {
            $this->writer->createApplicant($id, $returning !== null, [], []);
        }
        $names = array_map(fn ($i) => $this->people[$i]->name, $interviewers);
        $this->say($at, ($returning ? 'Returning applicant' : 'Interview').": $first $last".($pronouns ? " ($pronouns)" : '')
            ." of {$address[1]}, interviewed by {$names[0]}, {$names[1]} and {$names[2]}");
    }

    // The board's decision and the applicant's own choice, fixed per person and interview so they
    // come out the same if a run stops and another carries on.
    private function decide(Person $p): void
    {
        $r = Rng::for($this->traitSeed, 'decision', $p->id, $p->interviewOn);
        $o = $this->s['applications']['outcomes'];
        $sim = $this->s['simulation'];
        $start = strtotime($p->interviewOn);
        $p->decisionOn = date('Y-m-d', $start + $sim['decision_after_days'] * 86400);
        $denied = $r->chance($o['denied']);
        $joins = ! $denied && $r->chance($o['admitted'] / ($o['admitted'] + $o['abandoned']));
        $days = $joins ? max($sim['decision_after_days'] + 1, (int) round($r->fromPercentiles($this->s['applications']['days_to_admitted'])))
            : max(30, (int) round($r->fromPercentiles($this->s['applications']['days_to_abandoned'])));
        // members join at their orientation, on the first Tuesday on or after that day
        $joinTs = $start + $days * 86400;
        while ($joins && date('D', $joinTs) !== $sim['interview_weekday']) {
            $joinTs += 86400;
        }
        $p->joinOn = $joins ? date('Y-m-d', $joinTs) : null;
        $p->abandonOn = (! $joins && ! $denied) ? date('Y-m-d', $start + $days * 86400) : null;
        if ($denied) {
            $p->abandonOn = null;
        }
        $p->hiatusUntil = null;
        $p->suspendedUntil = null;
    }

    private function decision(Person $p, CarbonImmutable $at): void
    {
        $r = Rng::for($this->traitSeed, 'decision', $p->id, $p->interviewOn);
        $denied = $r->chance($this->s['applications']['outcomes']['denied']);
        if ($denied) {
            $this->setStatus($p, 'applicant-denied', $at, $this->rng->pick($this->board));
            $p->leftOn = $at->toDateString();
            $this->outcomes['denied']++;
            $this->say($at, "The board declines {$p->name}'s application");
        } else {
            $this->say($at, "The board approves {$p->name}'s application");
        }
    }

    private function join(Person $p, CarbonImmutable $at): void
    {
        $this->setStatus($p, 'active', $at, $this->rng->pick($this->fobAssigners ?: $this->board));
        $p->admittedOn = $at->toDateString();
        $p->lastVisitOn = $at->toDateString();
        $this->outcomes['admitted']++;
        $traits = Rng::for($this->traitSeed, 'person', $p->id, 'key');
        if ($p->keyId === null && $traits->chance($this->s['simulation']['orientation']['no_show_share'])) {
            $this->say($at, "{$p->name} pays and becomes a member, but does not come in for their new member orientation (no key fob)");

            return;
        }
        $this->orient($p, $at, false);
    }

    // New member orientation on a Tuesday evening: the member comes in through the open Front Door
    // a few minutes before $at, and at $at a fob assigner gives them their key fob (if they have
    // none). They stay for the evening, and may sit in on the interviews.
    private function orient(Person $p, CarbonImmutable $at, bool $late): void
    {
        $in = max($at->setTime(19, 0)->getTimestamp(), $at->getTimestamp() - $this->rng->int(5, 10) * 60);
        if ($p->keyId === null) {
            $this->writer->at($at);
            $this->writer->actor($this->rng->pick($this->fobAssigners ?: $this->board));
            $p->keyId = $this->writer->createKey($p->id, $this->fobCode($p));
            $p->keyRfid = md5($this->fobCode($p));
            $p->keysMade++;
            $p->fobOn = $at->toDateString();
        }
        $this->say($at, $late ? "{$p->name} finally comes in for their new member orientation, weeks after joining, and gets a key fob"
            : "{$p->name} joins as a member at their new member orientation and gets a key fob");
        $visit = $this->makeVisit($p, $at, $in, null, 'orientation');
        $this->visits[] = $visit;
        $this->orientedToday[$p->id] = true;
    }

    /** @var array<int, true> members at their orientation tonight (they may sit in on interviews) */
    private array $orientedToday = [];

    // The raw fob code: the user id as 10 digits, or for a replacement fob the user id plus the
    // number of fobs before it in the leading digits. kOS stores its md5.
    private function fobCode(Person $p): string
    {
        return sprintf('%010d', $p->keysMade * 100000000 + $p->id);
    }

    // ---- each night ------------------------------------------------------------------------

    private function nightly(CarbonImmutable $local): void
    {
        $date = $local->toDateString();
        $st = $this->s['staying'];
        $sim = $this->s['simulation'];
        foreach ($this->people as $p) {
            if ($p->founder) {
                continue;
            }
            $at = $local->setTime(1, $this->rng->int(0, 59));
            if ($p->status === 'hiatus' && $p->hiatusUntil !== null && $p->hiatusUntil <= $date) {
                if ($p->hiatusReturns) {
                    $p->status = 'active';
                    $p->history[$date] = 'active';
                    $p->hiatusUntil = null;
                    $this->writer->at($at);
                    $this->writer->actor(null);
                    $this->writer->syncUser($p->id, $date);
                    $this->say($at, "{$p->name} is back from hiatus");
                } else {
                    $this->later($this->daytime($local), function (CarbonImmutable $at) use ($p, $date) {
                        $by = $this->rng->pick($this->board);
                        $this->writer->at($at);
                        $this->writer->actor($by);
                        if ($p->hiatusEndStatusId) {
                            $this->writer->deleteStatus($p->hiatusEndStatusId);
                        }
                        $p->hiatusUntil = null;
                        $this->setStatus($p, 'inactive', $at, $by);
                        $p->leftOn = $date;
                        $this->say($at, "{$p->name} does not come back from hiatus; their membership ends");
                    });
                }

                continue;
            }
            if ($p->status === 'suspended' && $p->suspendedUntil !== null && $p->suspendedUntil <= $date) {
                $p->suspendedUntil = null;
                $this->later($this->daytime($local), function (CarbonImmutable $at) use ($p) {
                    $this->setStatus($p, 'active', $at, $this->rng->pick($this->board));
                    $this->say($at, "{$p->name}'s suspension ends");
                });

                continue;
            }
            if ($p->status === 'applicant' && $p->abandonOn !== null && $p->abandonOn <= $date) {
                $p->abandonOn = null;
                $this->later($this->daytime($local), function (CarbonImmutable $at) use ($p, $date) {
                    $this->setStatus($p, 'applicant-abandoned', $at, $this->rng->pick($this->board));
                    $p->leftOn = $date;
                    $this->outcomes['abandoned']++;
                    $this->say($at, "{$p->name} never came in to join; the application is closed as abandoned");
                });

                continue;
            }
            if ($p->status !== 'active' || $p->admittedOn === null || $p->admittedOn >= $date) {
                continue;
            }
            $since = (strtotime($date) - strtotime($p->lastVisitOn ?? $p->admittedOn)) / 86400;
            $tenure = (strtotime($date) - strtotime($p->admittedOn)) / 86400;
            $leave = $st['leave_per_day'] * self::bucket($st['leave_by_days_since_visit'], $since) * $sim['leave_scale']
                * ($tenure >= 1826 ? $sim['leave_after_5_years'] : ($tenure >= 730 ? $sim['leave_after_2_years'] : 1))
                * ($p->keyId === null && $tenure > $sim['orientation']['late_within_days'] ? $sim['orientation']['leave_boost_without_fob'] : 1);
            $hiatus = $st['hiatus_per_day'] * self::bucket($st['hiatus_by_days_since_visit'], $since) * $sim['hiatus_scale'];
            $at = $this->daytime($local);
            if ($this->rng->chance($leave)) {
                $status = (string) $this->rng->weighted($this->s['leaving']['status']);
                $this->later($at, function (CarbonImmutable $at) use ($p, $status, $date, $since) {
                    $this->setStatus($p, $status, $at, $this->rng->pick($this->board));
                    $p->leftOn = $date;
                    $this->say($at, match ($status) {
                        'terminated' => "{$p->name}'s membership is terminated by the board",
                        'inactive-abandoned' => "{$p->name} stops paying and is recorded as having abandoned their membership",
                        default => "{$p->name} cancels their membership",
                    }.' ('.(int) $since.' days since their last visit)');
                });
            } elseif ($this->rng->chance($hiatus)) {
                $this->later($at, function (CarbonImmutable $at) use ($p, $date, $since) {
                    $r = Rng::for($this->traitSeed, 'hiatus', $p->id, $date);
                    $days = max(30, (int) round($r->fromPercentiles($this->s['hiatus']['length_days'])));
                    $until = date('Y-m-d', strtotime($date) + $days * 86400);
                    $by = $this->rng->pick($this->board);
                    $this->setStatus($p, 'hiatus', $at, $by);
                    $p->hiatusEndStatusId = $this->writer->addStatus($p->id, 'active', $until, $by, 'Ending Hiatus');
                    $p->hiatusUntil = $until;
                    $p->hiatusReturns = $this->hiatusReturns($p->id, $date);
                    $this->say($at, "{$p->name} goes on hiatus until $until (".(int) $since.' days since their last visit)');
                });
            } elseif ($this->rng->chance($this->s['suspension']['per_member_year'] / 365)) {
                $this->later($at, function (CarbonImmutable $at) use ($p, $date) {
                    $this->setStatus($p, 'suspended', $at, $this->rng->pick($this->board));
                    $p->suspendedUntil = $this->suspensionEnd($p->id, $date);
                    $this->say($at, "{$p->name} is suspended by the board until {$p->suspendedUntil}");
                });
            } else {
                if ($p->keyId !== null && $this->rng->chance($sim['key_replacements_per_member_year'] / 365)) {
                    $this->later($at, function (CarbonImmutable $at) use ($p) {
                        $this->writer->at($at);
                        $this->writer->actor($this->rng->pick($this->fobAssigners ?: $this->board));
                        $old = $p->keyId;
                        $p->keyId = $this->writer->createKey($p->id, $this->fobCode($p));
                        $p->keyRfid = md5($this->fobCode($p));
                        $p->keysMade++;
                        $this->writer->deleteKey($old);
                        $this->say($at, "{$p->name} reports a lost key fob and is given a new one");
                    });
                }
                if ($this->rng->chance($this->s['profile']['password_changes_per_member_year'] / 365)) {
                    $this->later($this->daytime($local), function (CarbonImmutable $at) use ($p) {
                        $this->writer->at($at);
                        $this->writer->actor($p->id);
                        $p->passwordAlt = ! $p->passwordAlt;
                        $this->writer->changePassword($p->id, $p->passwordAlt);
                        $this->say($at, "{$p->name} changes their kOS password");
                    });
                }
            }
        }
        // authorizations removed by trainers
        // (the real rate, 4.67 a month, is for about 280 active members; it scales with the membership)
        $active = count(array_filter($this->people, fn ($p) => $p->status === 'active'));
        if ($this->rng->chance($this->s['training']['revocations_per_month'] / 30.44 * $active / 279)) {
            $held = [];
            foreach ($this->people as $p) {
                if (! $p->founder && $p->isMember()) {
                    foreach (array_keys($p->trained) as $g) {
                        if (! isset($p->trains[$g])) {
                            $held[] = [$p->id, $g];
                        }
                    }
                }
            }
            if ($held) {
                [$uid, $g] = $this->rng->pick($held);
                $trainers = array_values(array_filter(array_keys($this->people), fn ($i) => isset($this->people[$i]->trains[$g]) && $this->people[$i]->isMember()));
                $by = $trainers ? $this->rng->pick($trainers) : $this->chair;
                $this->later($this->daytime($local), function (CarbonImmutable $at) use ($uid, $g, $by) {
                    if (! isset($this->people[$uid]->trained[$g])) {
                        return;
                    }
                    $this->writer->at($at);
                    $this->writer->actor($by);
                    $this->writer->revoke($uid, $g);
                    unset($this->people[$uid]->trained[$g]);
                    $this->say($at, "{$this->people[$by]->name} removes {$this->people[$uid]->name}'s authorization on the {$this->gatekeepers[$g]['name']}");
                });
            }
        }
    }

    // Things decided overnight that people do during the day: [timestamp, order, action].
    private array $tasks = [];

    private function later(CarbonImmutable $at, \Closure $task): void
    {
        $this->tasks[] = [$at->getTimestamp(), count($this->tasks), $task];
    }

    // A time between 09:00 and 22:00 that day, when board members and trainers do their kOS work.
    private function daytime(CarbonImmutable $local): CarbonImmutable
    {
        return $local->setTime($this->rng->int(9, 21), $this->rng->int(0, 59), $this->rng->int(0, 59));
    }

    private static function bucket(array $multipliers, float $days): float
    {
        $m = 1.0;
        foreach ($multipliers as $from => $value) {
            if ($days >= $from) {
                $m = $value;
            }
        }

        return $m;
    }

    private function hiatusReturns(int $id, string $date): bool
    {
        return Rng::for($this->traitSeed, 'hiatus-return', $id, $date)->chance($this->s['hiatus']['returns_share']);
    }

    private function suspensionEnd(int $id, string $date): string
    {
        $days = max(3, (int) round(Rng::for($this->traitSeed, 'suspension', $id, $date)->fromPercentiles($this->s['suspension']['length_days'])));

        return date('Y-m-d', strtotime($date) + $days * 86400);
    }

    private function setStatus(Person $p, string $status, CarbonImmutable $at, int $by): void
    {
        $date = $at->toDateString();
        $this->writer->at($at);
        $this->writer->actor($by);
        $this->writer->addStatus($p->id, $status, $date, $by);
        $p->status = $status;
        $p->history[$date] = $status;
        // the app updates the member's status right away, as the person who changed it (only
        // changes dated ahead, like the end of a hiatus, wait for the nightly job)
        $this->writer->syncUser($p->id, $date);
    }

    // ---- people ----------------------------------------------------------------------------

    private function newPerson(int $id, string $name, string $email): Person
    {
        $p = new Person($id, $name, $email);
        $t = Rng::for($this->traitSeed, 'person', $id);
        $sim = $this->s['simulation'];
        $p->business = $t->chance($sim['business_share']);
        [$lo, $hi] = $sim['business_hours_per_week'];
        $p->businessHours = $p->business ? $lo + $t->float() * ($hi - $lo) : 0;
        $p->tuesdayRegular = $t->chance($sim['tuesday']['regular_share'] * ($p->business ? $sim['business_volunteer_boost'] : 1));
        $p->keenness = $t->fromPercentiles($this->s['visits']['days_per_year']);
        $p->halfLifeYears = $sim['keenness_half_life_years'] * exp(0.5 * ($t->float() + $t->float() + $t->float() - 1.5));
        $p->arrivalBias = $t->int(-1, 1);
        // how many tools they want to learn (12 means 12 or more); which ones depends on which
        // trainers they happen to meet, so every tool is equally popular
        $k = (int) $t->weighted($this->s['training']['tools_per_member']);
        $p->wantsTools = $k >= 12 ? $t->int(12, 20) : $k;
        $this->people[$id] = $p;
        ksort($this->people);

        return $p;
    }

    // A member number as the app makes one (random, 4 digits), not already taken (it is unique).
    private function memberId(): int
    {
        do {
            $n = $this->rng->int(1000, 9999);
        } while (isset($this->memberIds[$n]));
        $this->memberIds[$n] = true;

        return $n;
    }

    private array $memberIds = [];

    private function uniqueEmail(string $first, string $last): string
    {
        $base = strtolower(preg_replace('/[^a-z]/i', '', Str::ascii($first)).'.'
            .preg_replace('/[^a-z]/i', '', Str::ascii($last)));
        $email = "$base@example.com";
        for ($n = 2; isset($this->emails[$email]); $n++) {
            $email = "$base$n@example.com";
        }
        $this->emails[$email] = true;

        return $email;
    }

    private function pickAddress(): array
    {
        $n = count($this->addressPool);
        $i = $this->rng->int(0, $n - 1);
        for ($k = 0; $k < $n && isset($this->usedAddresses[$this->addressPool[($i + $k) % $n][0]]); $k++);
        $a = $this->addressPool[($i + $k) % $n];
        $this->usedAddresses[$a[0]] = true;

        return $a;
    }

    private function kmFor(?string $address): ?float
    {
        static $index = null;
        $index ??= array_column($this->addressPool, 3, 0);

        return isset($index[$address]) ? (float) $index[$address] : null;
    }

    private function pickPronouns(CarbonImmutable $at): ?string
    {
        $pr = $this->s['profile'];
        if ($at->toDateString() < $pr['pronouns_asked_from']) {
            return null;
        }
        $byYear = $pr['pronouns_stated_share_by_year'];
        $share = $byYear[$at->year] ?? ($at->year > array_key_last($byYear) ? end($byYear) : reset($byYear));
        if (! $this->rng->chance($share)) {
            return null;
        }
        $group = (string) $this->rng->weighted($pr['pronouns']);

        return $group === 'other' ? $this->rng->pick($pr['pronouns_other_values']) : $group;
    }

    // Three members in the building at the time, who have been members a while. Founders are
    // most of them at first and fade out (they still host); the regulars are the likeliest.
    private function pickInterviewers(CarbonImmutable $at): array
    {
        $t = $this->s['simulation']['tuesday'];
        $ts = $at->getTimestamp();
        $date = $at->toDateString();
        $founderWeight = self::byYear($t['founder_interview_weight_by_year'], $at->year);
        $weights = [];
        $fallback = [];
        foreach ($this->visits as $v) {
            $p = $this->people[$v['p']];
            if ($v['start'] > $ts || $v['end'] <= $ts || $p->status !== 'active' || isset($weights[$p->id])) {
                continue;
            }
            $fallback[$p->id] = 1;
            $tenure = $p->admittedOn ? (strtotime($date) - strtotime($p->admittedOn)) / 86400 : 0;
            if ($p->founder) {
                $weights[$p->id] = max($founderWeight, 0.001);
            } elseif (isset($this->orientedToday[$p->id])) {
                $weights[$p->id] = $this->s['simulation']['orientation']['interviewer_weight'];
            } elseif ($tenure >= $t['interviewer_after_days']) {
                $weights[$p->id] = $p->tuesdayRegular ? $t['regular_weight'] : 1;
            }
        }
        $chosen = [];
        foreach ([$weights, $fallback] as $pool) {
            $pool = array_diff_key($pool, array_flip($chosen));
            while (count($chosen) < 3 && $pool) {
                $id = (int) $this->rng->weighted($pool);
                $chosen[] = $id;
                unset($pool[$id]);
            }
        }
        if (count($chosen) < 3) {              // not enough people in: founders step in
            $chosen = array_merge($chosen, array_slice($this->rng->shuffle(array_values(array_diff($this->board, $chosen))), 0, 3 - count($chosen)));
        }
        foreach ($chosen as $id) {
            $this->interviewsBy[$at->year][$this->people[$id]->founder ? 'founders' : 'members'] =
                ($this->interviewsBy[$at->year][$this->people[$id]->founder ? 'founders' : 'members'] ?? 0) + 1;
        }

        return $chosen;
    }

    /** @var array<int, array<string, int>> year => founders/members => interviewer places */
    public array $interviewsBy = [];

    private function form(): array
    {
        if ($this->form === null) {
            $f = json_decode(file_get_contents($this->dataDir.'/application-form.json'), true);
            $this->form = ['id' => $f['id'], 'name' => $f['name'], 'fields' => $f['fields']];
        }

        return $this->form;
    }

    // The application as the app stores it: the form's own questions (one sentence of filler text
    // each), then the fixed contact fields.
    private function answers(Generator $faker, array $user, array $interviewers): array
    {
        $out = [];
        foreach ($this->form()['fields'] as $uuid => $field) {
            $value = match ($field['type']) {
                'switch' => $field['on'],
                default => str_starts_with($field['label'], 'Interviewing Members')
                    ? implode(', ', array_map(fn ($i) => $this->people[$i]->name, $interviewers))
                    : $faker->sentence(),
            };
            $out[$uuid] = ['label' => $field['label'], 'value' => $value, 'type' => $field['type']];
        }
        foreach (['first_name' => 'First Name', 'last_name' => 'Last Name', 'first_preferred' => 'Preferred First Name',
            'last_preferred' => 'Preferred Last Name', 'pronouns' => 'Preferred Pronouns', 'email' => 'Email Address',
            'phone' => 'Phone Number', 'address' => 'Street Address', 'city' => 'City', 'province' => 'Province',
            'postal' => 'Postal Code', 'photo' => 'Photo'] as $key => $label) {
            $out[$key] = ['label' => $label, 'value' => $user[$key] ?? null, 'type' => 'input'];
        }

        return $out;
    }

    // ---- the log ---------------------------------------------------------------------------

    private function say(CarbonImmutable $at, string $text): void
    {
        $this->log[] = [$at->getTimestamp(), $this->seq++, $at->format('Y-m-d H:i').'  '.$text];
    }

    private function flushLog(): void
    {
        usort($this->log, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        foreach ($this->log as $line) {
            ($this->out)($line[2]);
        }
        $this->log = [];
    }
}
