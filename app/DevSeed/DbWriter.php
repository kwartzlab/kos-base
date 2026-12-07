<?php

namespace App\DevSeed;

use App\Models\Authorization;
use App\Models\FormSubmission;
use App\Models\Key;
use App\Models\TeamAssignment;
use App\Models\User;
use App\Models\UserRole;
use App\Models\UserStatus;
use App\Support\Images;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use OwenIt\Auditing\Models\Audit;

/**
 * Writes the simulation to the database through the app's own models, so every row looks as if
 * the app had made it and the audit log fills in (each entry credited to the member who did it,
 * and tagged devseed:gen so the generator can tell its own work from manual test data).
 */
final class DbWriter implements Writer
{
    // bcrypt (cost 12) of "secret", two different salts: a password change swaps between them so
    // the audit log records a change while every account keeps the development password.
    public const PASSWORD_HASHES = [
        '$2y$12$FmH9J3oJE83L9bwNe0mTaer/pzOJvJSnZ4ivZUldgvxORk/gzULHW',
        '$2y$12$aDbUpT38qjAD4NPeHtikqu/wZLVUrysWj.u1vHmFHdBh.ea9JMZTe',
    ];

    public const TAG = 'devseed:gen';

    // Generated swipes carry this in meta_data (swipes have no audit entry to tag). Real devices
    // send their own metadata, and nothing in kOS reads the column.
    public const SWIPE_META = '{"synthetic":"devseed:gen"}';

    // True while a simulated day is being written: audit entries made in this process meanwhile
    // are the generator's, and get TAG. Entries from other processes (someone using kOS during a
    // run) are never tagged.
    private static bool $tagging = false;

    // The event dispatcher the tagging listener is registered on (a new application, as in
    // tests, has a new one and needs it again).
    private static ?int $listeningOn = null;

    public const MARKER = 'devseed/marker.json';

    private CarbonImmutable $now;

    private array $actors = [];

    private array $swipes = [];

    private ?string $photoDir = null;

    public function __construct(private string $placeholderPhoto)
    {
        // The last check before the first write, whatever started the run.
        SyntheticDataGuard::assertSafe();
        // Audit from the console too, and keep the timestamps in the generator's own entries
        // (kOS leaves them out), so a rollback can put a deleted row back exactly as it was.
        config(['audit.console' => true, 'audit.timestamps' => true]);
        $audit = config('audit.implementation', Audit::class);
        $dispatcher = spl_object_id($audit::getEventDispatcher());
        if (self::$listeningOn !== $dispatcher) {
            $audit::creating(function ($entry) {
                if (self::$tagging) {
                    $entry->tags = self::TAG;
                }
            });
            self::$listeningOn = $dispatcher;
        }
    }

    public function at(CarbonImmutable $local): void
    {
        $this->now = $local;
        Carbon::setTestNow($local);
        \Carbon\Carbon::setTestNow($local);
        CarbonImmutable::setTestNow($local);
    }

    public function actor(?int $userId): void
    {
        $guard = Auth::guard('web');
        if ($userId === null) {
            $guard->forgetUser();

            return;
        }
        $this->actors[$userId] ??= User::find($userId);
        $guard->setUser($this->actors[$userId]);
    }

    public function nextUserId(): int
    {
        return (int) DB::table('users')->max('id') + 1;
    }

    public function createApplicant(int $userId, bool $returning, array $user, array $submission): void
    {
        $user['photo'] = $this->photo($userId);
        if ($returning) {
            $model = User::find($userId);
            foreach ($user as $field => $value) {
                if ($field !== 'email' && $field !== 'member_id') {
                    $model->$field = $value;
                }
            }
            $model->save();
        } else {
            User::forceCreate(['id' => $userId] + $user);
        }
        $today = $this->now->toDateString();
        UserStatus::forceCreate(['status' => 'applicant', 'user_id' => $userId, 'updated_by' => 0,
            'created_at' => $today, 'updated_at' => $today]);
        FormSubmission::forceCreate($submission + ['user_id' => $userId]);
    }

    public function addStatus(int $userId, string $status, string $date, int $updatedBy, ?string $note = null): int
    {
        $row = new UserStatus(['user_id' => $userId, 'updated_by' => $updatedBy, 'created_at' => $date,
            'updated_at' => $this->now->toDateString()]);
        $row->status = $status;
        if ($note !== null) {
            $row->note = $note;
        }
        $row->save();      // created_at and updated_at are set above, so Eloquent keeps them

        return $row->id;
    }

    public function deleteStatus(int $statusId): void
    {
        UserStatus::find($statusId)?->delete();
    }

    public function syncUser(int $userId, string $today): ?string
    {
        // as App\Traits\UserStatusTrait, but on the simulated day rather than the real one
        $user = User::find($userId);
        $current = UserStatus::where('user_id', $userId)->where('created_at', '<', $today.' 23:59:59')
            ->orderByDesc('created_at')->orderByDesc('id')->first();
        if ($current === null || $user->status === $current->status) {
            return null;
        }
        if ($user->status === 'applicant' && $current->status === 'active') {
            $user->date_admitted = $current->created_at;
        }
        if (in_array($current->status, ['inactive', 'inactive-abandoned', 'inactive-in-memoriam', 'terminated'])) {
            $user->date_withdrawn = $current->created_at;
        }
        $user->status = $current->status;
        $user->save();

        return $current->status;
    }

    public function createKey(int $userId, string $rawCode): int
    {
        return Key::forceCreate(['user_id' => $userId, 'rfid' => md5($rawCode), 'description' => 'Key fob'])->id;
    }

    public function deleteKey(int $keyId): void
    {
        Key::find($keyId)?->delete();
    }

    public function authorize(int $userId, int $gatekeeperId): void
    {
        Authorization::forceCreate(['user_id' => $userId, 'gatekeeper_id' => $gatekeeperId]);
    }

    public function revoke(int $userId, int $gatekeeperId): void
    {
        Authorization::where(['user_id' => $userId, 'gatekeeper_id' => $gatekeeperId])->get()->each->delete();
    }

    public function addTeamAssignment(int $userId, int $teamId, int $gatekeeperId, string $role, int $approvedBy): void
    {
        TeamAssignment::forceCreate(['user_id' => $userId, 'team_id' => $teamId, 'gatekeeper_id' => $gatekeeperId,
            'team_role' => $role, 'status' => 'active', 'approved_by' => $approvedBy]);
    }

    public function addRole(int $userId, int $roleId): void
    {
        UserRole::forceCreate(['user_id' => $userId, 'role_id' => $roleId]);
    }

    public function changePassword(int $userId, bool $alternate): void
    {
        $user = User::find($userId);
        $user->password = self::PASSWORD_HASHES[$alternate ? 1 : 0];
        $user->save();
    }

    public function swipe(array $row): void
    {
        $this->swipes[] = ['meta_data' => self::SWIPE_META] + $row;
    }

    public function endHour(): void
    {
        if ($this->swipes) {
            foreach (array_chunk($this->swipes, 500) as $chunk) {
                DB::table('authentications')->insert($chunk);
            }
            $this->swipes = [];
        }
    }

    public function beginDay(): void
    {
        DB::beginTransaction();
        self::$tagging = true;
    }

    public function endDay(CarbonImmutable $lastHourUtc): void
    {
        self::$tagging = false;
        DB::commit();
        self::writeMarker($lastHourUtc);
    }

    // Stops tagging after a run that ended part way through a day (an error or a closed page);
    // the open day's transaction is rolled back by the caller.
    public static function stopTagging(): void
    {
        self::$tagging = false;
    }

    // The last hour (UTC) the generator finished in this database, or null if it never ran here.
    public static function readMarker(): ?CarbonImmutable
    {
        $file = storage_path('app/'.self::MARKER);
        if (! is_file($file)) {
            return null;
        }
        $data = json_decode(file_get_contents($file), true);
        if (($data['database'] ?? null) !== self::database()) {
            return null;
        }

        return CarbonImmutable::parse($data['last_hour_utc'], 'UTC');
    }

    public static function writeMarker(CarbonImmutable $lastHourUtc): void
    {
        File::ensureDirectoryExists(storage_path('app/devseed'));
        file_put_contents(storage_path('app/'.self::MARKER), json_encode([
            'database' => self::database(), 'last_hour_utc' => $lastHourUtc->format('Y-m-d H:i:s'),
        ]));
    }

    public static function forgetMarker(): void
    {
        @unlink(storage_path('app/'.self::MARKER));
    }

    private static function database(): string
    {
        $c = config('database.default');

        return config("database.connections.$c.host").'/'.config("database.connections.$c.database");
    }

    // Gives the new member their own copy of the placeholder photo (all sizes the app makes), so a
    // developer can replace one member's photo without touching anyone else's.
    private function photo(int $userId): ?string
    {
        if (! is_file($this->placeholderPhoto)) {
            return null;
        }
        if ($this->photoDir === null) {
            $this->photoDir = storage_path('app/devseed/photo');
            if (! is_file($this->photoDir.'/placeholder-128px.jpeg') || filemtime($this->photoDir.'/placeholder.png') < filemtime($this->placeholderPhoto)) {
                File::ensureDirectoryExists($this->photoDir);
                copy($this->placeholderPhoto, $this->photoDir.'/placeholder.png');
                $img = Images::read($this->photoDir.'/placeholder.png');
                $img->save($this->photoDir.'/placeholder.jpeg', quality: Images::JPEG_QUALITY);
                foreach ([512, 256, 128] as $size) {
                    $img->resize($size, $size)->save($this->photoDir."/placeholder-{$size}px.jpeg", quality: Images::JPEG_QUALITY);
                }
            }
        }
        $name = sprintf('devseed-%06d', $userId);
        $target = public_path('storage/images/users');
        File::ensureDirectoryExists($target);
        foreach (['.png', '.jpeg', '-512px.jpeg', '-256px.jpeg', '-128px.jpeg'] as $suffix) {
            copy($this->photoDir.'/placeholder'.$suffix, "$target/$name$suffix");
        }

        return $name;
    }
}
