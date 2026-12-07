<?php

/*
 * Builds the base seed (organization data and founders) into an EMPTY scratch database, through
 * the app's own models, so the rows and the audit log look exactly as the app writes them.
 * build-base-seed.sh runs it and dumps the result to base-seed.sql; see README-base-seed.md.
 *
 * Refuses to run unless the configured database is named kos_base_build, because it starts
 * with migrate:fresh.
 *
 * Usage (from the app root, with DB_* pointing at the scratch database):
 *     php database/seeders/data/build-base-seed.php
 */

use App\Models\Authorization;
use App\Models\Form;
use App\Models\Gatekeeper;
use App\Models\Key;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\Team;
use App\Models\TeamAssignment;
use App\Models\User;
use App\Models\UserRole;
use App\Models\UserStatus;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const BUILD_DATABASE = 'kos_base_build';
// bcrypt (cost 12, the app's default) of "secret". Fixed, so rebuilding gives the same file.
const PASSWORD_HASH = '$2y$12$FmH9J3oJE83L9bwNe0mTaer/pzOJvJSnZ4ivZUldgvxORk/gzULHW';
const BASE_TAG = 'devseed:base';
// Gatekeeper auth keys are made from this, so they are the same on every install.
const KEY_SEED = 20180101;

require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$connection = config('database.default');
if (config("database.connections.$connection.database") !== BUILD_DATABASE) {
    fwrite(STDERR, 'Refusing to run: the database must be '.BUILD_DATABASE.', not '
        .config("database.connections.$connection.database")."\n");
    exit(1);
}

set_exception_handler(function (Throwable $e) {   // make any failure fail the build
    fwrite(STDERR, get_class($e).': '.$e->getMessage().' at '.$e->getFile().':'.$e->getLine()."\n");
    exit(1);
});

$data = __DIR__;
$org = require "$data/organization.php";
$founders = require "$data/founders.php";
$form = json_decode(file_get_contents("$data/application-form.json"));

if (Artisan::call('migrate:fresh', ['--force' => true]) !== 0) {
    fwrite(STDERR, Artisan::output());
    exit(1);
}
config(['audit.console' => true]);   // record audits for these console-made rows, as the app would

// The clock: everything happens on the start date, in order, a few seconds apart.
$clock = Carbon::parse($org['founded_on'].' 09:00:00', config('app.timezone'));
$tick = function (int $seconds = 1) use (&$clock) {
    $clock = $clock->copy()->addSeconds($seconds);
    Carbon::setTestNow($clock);
    \Carbon\Carbon::setTestNow($clock);
};
$tick(0);

// ---- organization ------------------------------------------------------------------------
$roleId = [];
foreach ($org['roles'] as $r) {
    $role = Role::forceCreate(['id' => $r['id'], 'name' => $r['name'], 'description' => $r['description']]);
    $roleId[$r['name']] = $role->id;
    foreach ($r['permissions'] as $p) {
        [$object, $operation] = explode(':', $p);
        RolePermission::forceCreate(['role_id' => $role->id, 'object' => $object, 'operation' => $operation]);
    }
    $tick();
}
foreach ($org['teams'] as $t) {
    Team::forceCreate(['id' => $t['id'], 'name' => $t['name'], 'description' => $t['description']]);
    $tick();
}
$gatekeepers = [];
foreach ($org['gatekeepers'] as $g) {
    $gatekeepers[$g['id']] = Gatekeeper::forceCreate([
        'id' => $g['id'], 'name' => $g['name'], 'description' => $g['description'] ?? null,
        'type' => $g['type'], 'status' => $g['status'], 'is_default' => $g['is_default'],
        'team_id' => $g['team_id'], 'shared_auth' => $g['shared_auth'] ?? 0,
        'auth_expires' => $g['auth_expires'] ?? 0, 'auth_expiry_type' => $g['auth_expiry_type'] ?? 'revoke',
        'training_desc' => $g['training_desc'] ?? null, 'training_eta' => $g['training_eta'] ?? null,
        'training_prereq' => $g['training_prereq'] ?? 0, 'wiki_page' => $g['wiki_page'] ?? null,
        // A development secret, made from the seed so every install has the same one.
        'auth_key' => substr(hash('sha256', 'devseed:'.KEY_SEED.":gatekeeper:{$g['id']}"), 0, 32),
        'ip_address' => $g['has_device'] ? '10.0.0.'.(100 + $g['id']) : null,
    ]);
    $tick();
}
$json = fn ($v) => $v === null ? null : json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
Form::forceCreate([
    'id' => $form->id, 'name' => $form->name, 'description' => $form->description, 'status' => $form->status,
    'special_form' => $form->special_form, 'fields' => $json($form->fields),
    'conditions' => $json($form->conditions), 'actions' => $json($form->actions),
]);

// ---- founders ----------------------------------------------------------------------------
$tick(3600 - 1);   // 10:00
$address = fn (string $s) => Str::of(Str::ascii($s))->lower()->replace([' ', "'"], ['', ''])->toString();
$chair = $founders[0]['member_id'];
$boardTeam = Team::where('name', 'Board of Directors')->value('id');
foreach ($founders as $f) {
    $first = $f['first_preferred'] ?? $f['first_name'];
    $user = User::forceCreate([
        'id' => $f['member_id'], 'member_id' => $f['member_id'],
        'first_name' => $f['first_name'], 'last_name' => $f['last_name'],
        'first_preferred' => $f['first_preferred'] ?? null, 'last_preferred' => $f['last_preferred'] ?? null,
        'pronouns' => $f['pronouns'], 'show_pronouns' => $f['show_pronouns'] ?? 0,
        'email' => $address($f['first_name']).'.'.$address($f['last_name']).'@example.com',
        'google_account' => $address($first).'.'.$address($f['last_name']).'@fake.kwartzlab.ca',
        'password' => PASSWORD_HASH, 'status' => UserStatus::STATUS_ACTIVE,
        'phone' => '000-000-0000', 'address' => $f['address'], 'city' => $f['city'],
        'province' => 'Ontario', 'postal' => $f['postal'], 'date_admitted' => $clock,
    ]);
    $tick();
    UserStatus::forceCreate(['user_id' => $user->id, 'status' => UserStatus::STATUS_ACTIVE, 'updated_by' => 0]);
    $tick();
    // The raw fob code is the member number as 10 digits (founder 1: 0000000001); kOS stores its md5.
    Key::forceCreate(['user_id' => $user->id, 'rfid' => md5(sprintf('%010d', $f['member_id'])), 'description' => 'Key fob']);
    $tick();
    foreach ($f['roles'] as $name) {
        UserRole::forceCreate(['user_id' => $user->id, 'role_id' => $roleId[$name]]);
        $tick();
    }
    foreach ($f['leads'] as $teamId) {
        TeamAssignment::forceCreate(['user_id' => $user->id, 'team_id' => $teamId, 'gatekeeper_id' => 0,
            'team_role' => 'lead', 'status' => 'active', 'approved_by' => 0]);
        $tick();
    }
    if (in_array('BoD', $f['roles']) && ! in_array($boardTeam, $f['leads'])) {   // board members sit on the board's team
        TeamAssignment::forceCreate(['user_id' => $user->id, 'team_id' => $boardTeam, 'gatekeeper_id' => 0,
            'team_role' => 'sme', 'status' => 'active', 'approved_by' => 0]);
        $tick();
    }
    foreach ($f['trains'] as $gatekeeperId) {
        Authorization::forceCreate(['user_id' => $user->id, 'gatekeeper_id' => $gatekeeperId]);
        $tick();
        TeamAssignment::forceCreate(['user_id' => $user->id, 'team_id' => $gatekeepers[$gatekeeperId]->team_id,
            'gatekeeper_id' => $gatekeeperId, 'team_role' => 'trainer', 'status' => 'active', 'approved_by' => $chair]);
        $tick();
    }
    $tick(60);
}

// Mark every audit entry as base seed (the generator marks its own entries differently).
DB::table('audits')->update(['tags' => BASE_TAG]);

foreach (['roles', 'role_permissions', 'teams', 'gatekeepers', 'forms', 'users', 'user_statuses', 'keys',
    'user_roles', 'team_assignments', 'authorizations', 'audits'] as $table) {
    printf("%-18s %d\n", $table, DB::table($table)->count());
}
