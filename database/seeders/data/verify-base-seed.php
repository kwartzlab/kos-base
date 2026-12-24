<?php

/*
 * Checks a database freshly loaded with base-seed.sql (verify-base-seed.sh runs it). Prints one
 * line per check and exits non-zero if any fails. Refuses any database but kos_base_verify.
 */

use App\Models\Gatekeeper;
use App\Models\Role;
use App\Models\Team;
use App\Models\TeamAssignment;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$connection = config('database.default');
if (config("database.connections.$connection.database") !== 'kos_base_verify') {
    fwrite(STDERR, "Refusing to run: the database must be kos_base_verify\n");
    exit(1);
}

set_exception_handler(function (Throwable $e) {
    fwrite(STDERR, 'FAIL  '.get_class($e).': '.$e->getMessage().' at '.$e->getFile().':'.$e->getLine()."\n");
    exit(1);
});

$org = require __DIR__.'/organization.php';
$founders = require __DIR__.'/founders.php';
$failed = 0;
$check = function (string $what, bool $ok, string $detail = '') use (&$failed) {
    $failed += $ok ? 0 : 1;
    echo ($ok ? 'ok    ' : 'FAIL  ').$what.($detail !== '' ? " ($detail)" : '')."\n";
};

$check('teams, gatekeepers and roles match organization.php',
    Team::count() === count($org['teams']) && Gatekeeper::count() === count($org['gatekeepers']) && Role::count() === count($org['roles']));
$check('teams and gatekeepers are numbered from 1 with no gaps',
    Team::pluck('id')->all() === range(1, Team::count()) && Gatekeeper::orderBy('id')->pluck('id')->all() === range(1, Gatekeeper::count()));
$check('team 1 is the Board of Directors and team 2 the IT Team, the rest alphabetical',
    Team::find(1)?->name === 'Board of Directors' && Team::find(2)?->name === 'IT Team'
    && ($rest = Team::where('id', '>', 2)->orderBy('id')->pluck('name')->all()) === collect($rest)->sortBy(fn ($n) => strtolower($n))->values()->all());
$check('the 4 doors are gatekeepers 1 to 4',
    Gatekeeper::where('type', 'doorway')->orderBy('id')->pluck('id')->all() === [1, 2, 3, 4]);
$tools = Gatekeeper::where('type', '!=', 'doorway')->orderBy('id')->get();
$check('tools are grouped by team in team order and sorted by name, tools with no team last',
    $tools->map(fn ($g) => [$g->team_id ?: PHP_INT_MAX, strtolower($g->name)])->all()
        === $tools->map(fn ($g) => [$g->team_id ?: PHP_INT_MAX, strtolower($g->name)])->sort()->values()->all());
$check('the Members Entrance is an enabled default door',
    ($g = Gatekeeper::where('name', 'Members Entrance')->first()) && $g->type === 'doorway' && $g->status === 'enabled' && $g->is_default == 1);
$check('4 doors', Gatekeeper::where('type', 'doorway')->count() === 4);

$noTrainer = Gatekeeper::where('type', 'lockout')->get()->filter(fn ($g) => $g->trainers()->count() !== 1)->pluck('id')->all();
$check('every tool has exactly one trainer', $noTrainer === [], implode(',', $noTrainer));
$unauth = TeamAssignment::where('team_role', 'trainer')->get()
    ->filter(fn ($a) => ! DB::table('authorizations')->where(['user_id' => $a->user_id, 'gatekeeper_id' => $a->gatekeeper_id])->exists())->count();
$check('every trainer is authorized on the tool they train', $unauth === 0, "$unauth not");
$wrongTeam = TeamAssignment::where('team_role', 'trainer')->get()->filter(fn ($a) => $a->team_id != Gatekeeper::find($a->gatekeeper_id)->team_id)->count();
$check("trainer assignments carry the tool's team", $wrongTeam === 0);
$leads = Team::all()->filter(fn ($t) => TeamAssignment::where(['team_id' => $t->id, 'team_role' => 'lead'])->count() !== 1)->pluck('name')->all();
$check('every team has exactly one lead', $leads === [], implode(', ', $leads));

$holders = fn ($name) => DB::table('user_roles')->join('roles', 'roles.id', '=', 'user_roles.role_id')->where('roles.name', $name)->count();
$check('7 board members', $holders(Role::ROLE_BOD_NAME) === 7);
foreach ([Role::ROLE_SUPERUSER_NAME, Role::ROLE_KEY_FOB_ASSIGNER_NAME, Role::ROLE_BOOKKEEPER_NAME, 'Approved Trainers'] as $r) {
    $check("someone holds $r", $holders($r) > 0, (string) $holders($r));
}

$jane = User::find(1);
$check('Jane Sagan (the default testing persona) has the developer tools and is not a superuser',
    $holders('Developers') === 1 && $jane->is_allowed('dev', 'tools') && ! $jane->is_superuser());
$check('John Perry is the only superuser',
    $holders(Role::ROLE_SUPERUSER_NAME) === 1 && User::find(4)->is_superuser());

$users = User::orderBy('id')->get();
$check('founders loaded with their member numbers as ids', $users->count() === count($founders)
    && $users->every(fn ($u) => $u->id === $u->member_id));
$check('all founders active, with one active status entry (current today) and one key',
    $users->every(fn ($u) => $u->status === 'active' && $u->status_history()->count() === 1
        && $u->current_status()->first()?->status === 'active' && $u->keys()->count() === 1));
$check('emails are valid and unique', $users->every(fn ($u) => filter_var($u->email, FILTER_VALIDATE_EMAIL))
    && $users->pluck('email')->unique()->count() === $users->count());
$check('password "secret" works and needs no rehash (no hash written to the audit log at login)',
    $users->every(fn ($u) => Hash::check('secret', $u->password) && ! Hash::needsRehash($u->password)));
$check('preferred names are used for display', User::find(2)->get_name() === 'Kathy Perry', User::find(2)->get_name());
$check('key fob code 0000000001 belongs to founder 1', DB::table('keys')->where('rfid', md5('0000000001'))->value('user_id') === 1);

$untagged = DB::table('audits')->where(fn ($q) => $q->whereNull('tags')->orWhere('tags', '<>', 'devseed:base'))->count();
$check('every audit entry is tagged devseed:base', $untagged === 0, "$untagged untagged");
$missing = 0;
foreach (['users' => 'User', 'keys' => 'Key', 'user_statuses' => 'UserStatus', 'user_roles' => 'UserRole',
    'team_assignments' => 'TeamAssignment', 'authorizations' => 'Authorization', 'gatekeepers' => 'Gatekeeper',
    'teams' => 'Team', 'roles' => 'Role', 'role_permissions' => 'RolePermission', 'forms' => 'Form'] as $table => $model) {
    $audited = DB::table('audits')->where(['auditable_type' => "App\\Models\\$model", 'event' => 'created'])->pluck('auditable_id')->all();
    $missing += count(array_diff(DB::table($table)->pluck('id')->all(), $audited));
}
$check('every row has its "created" audit entry', $missing === 0, "$missing missing");
$start = (require __DIR__.'/organization.php')['founded_on'];
$check("everything is dated on the start date ($start)",
    DB::table('audits')->whereDate('created_at', '<>', $start)->count() === 0
    && DB::table('users')->whereDate('created_at', '<>', $start)->count() === 0);

$form = DB::table('forms')->where('special_form', 'new_user_app')->first();
$check('the membership application form is there and its fields decode', $form && is_object(json_decode($form->fields)),
    $form ? count((array) json_decode($form->fields)).' fields' : 'missing');

exit($failed ? 1 : 0);
