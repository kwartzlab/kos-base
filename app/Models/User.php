<?php

namespace App\Models;

use App\Support\AuditRedacted;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

#[Fillable('first_name', 'last_name', 'first_preferred', 'last_preferred', 'email', 'password', 'status', 'acl', 'member_id', 'phone', 'address', 'city', 'province', 'postal', 'photo', 'notes', 'pronouns', 'date_applied')]
#[Hidden('password', 'remember_token')]
class User extends Authenticatable implements AuditableContract
{
    // the people listed in the member directory, whose profiles every member can open
    public const DIRECTORY_STATUSES = ['active', 'hiatus'];

    use AuditableTrait;
    use HasFactory;
    use Notifiable;

    /**
     * Attributes to exclude from the Audit.
     *
     * @var array
     */
    protected $auditExclude = [
        'remember_token',
    ];

    /**
     * The audit log records that the password changed, never the hash: a log of hashes could be
     * cracked offline, guess by guess.
     *
     * @var array
     */
    protected $attributeModifiers = [
        'password' => AuditRedacted::class,
    ];

    protected function casts(): array
    {
        return [
            'date_applied' => 'datetime',
            'date_admitted' => 'datetime',
            'date_hiatus_start' => 'datetime',
            'date_hiatus_end' => 'datetime',
            'date_withdrawn' => 'datetime',
        ];
    }

    public function keys(): HasMany
    {
        return $this->hasMany(Key::class);
    }

    public function authentications(): HasMany
    {
        return $this->hasMany(Authentication::class);
    }

    public function authorizations(): HasMany
    {
        return $this->hasMany(Authorization::class);
    }

    public function socials(): HasMany
    {
        return $this->hasMany(UserSocial::class);
    }

    public function skills(): HasMany
    {
        return $this->hasMany(UserSkill::class);
    }

    public function certs(): HasMany
    {
        return $this->hasMany(UserCert::class);
    }

    public function status_history(): HasMany
    {
        return $this->hasMany(UserStatus::class)->orderby('created_at');
    }

    public function flags(): HasMany
    {
        return $this->hasMany(UserFlag::class);
    }

    // returns first instance of status type
    public function first_status($type = null): HasMany
    {
        if ($type == null) {
            return $this->hasMany(UserStatus::class)->orderby('created_at')->limit(1);
        } else {
            return $this->hasMany(UserStatus::class)->where('status', $type)->orderby('created_at')->limit(1);
        }
    }

    // returns last instance of status type
    public function last_status($type = null): HasMany
    {
        if ($type == null) {
            return $this->hasMany(UserStatus::class)->orderby('created_at', 'desc')->limit(1);
        } else {
            return $this->hasMany(UserStatus::class)->where('status', $type)->orderby('created_at', 'desc')->limit(1);
        }
    }

    public function current_status(): HasMany
    {
        return $this->hasMany(UserStatus::class)->where('created_at', '<', date('Y-m-d H:i:s', strtotime('tomorrow midnight')))->orderby('created_at', 'desc')->limit(1);
    }

    // true if the signed-in member may open this person's profile: their own, anyone's in the
    // directory, or with permission to manage users, anyone's
    public function profile_is_open(): bool
    {
        return $this->id == Auth::id() || in_array($this->status, self::DIRECTORY_STATUSES, true) || Gate::allows('manage-users');
    }

    public function team_assignments($team_id = 'all'): HasMany
    {
        if ($team_id == 'all') {
            return $this->hasMany(TeamAssignment::class);
        } else {
            return $this->hasMany(TeamAssignment::class)->where('team_id', $team_id);
        }
    }

    // returns user's membership application (if exists)
    public function memberapp(): HasMany
    {
        return $this->hasMany(FormSubmission::class, 'user_id', 'id')->where('special_form', 'new_user_app');
    }

    // returns all forms the user has submitted (with optional special form filter)
    public function submitted_forms($special_form = null): HasMany
    {
        if ($special_form != null) {
            return $this->hasMany(FormSubmission::class, 'submitted_by', 'id')->where('special_form', $special_form)->orderby('created_at');
        } else {
            return $this->hasMany(FormSubmission::class, 'submitted_by', 'id')->orderby('created_at');
        }
    }

    // return user's full name
    public function get_name($piece = null)
    {
        $first_name = $this->first_preferred ?? $this->first_name;
        $last_name = $this->last_preferred ?? $this->last_name;

        switch ($piece) {
            case 'first':
                return $first_name;
                break;
            case 'last':
                return $last_name;
                break;
            default:
                return $first_name.' '.$last_name;
        }
    }

    // returns all trainer records for current user
    public function trainer_for()
    {
        $result = Trainers::where('user_id', $this->id)->get();
        if ($result->count() === 0) {
            return null;
        } else {
            return $result;
        }
    }

    // returns true or false if user is authorized for specified gatekeeper
    public function is_authorized($gatekeeper_id)
    {
        $result = Authorization::where('user_id', $this->id)->where('gatekeeper_id', $gatekeeper_id)->get();
        if ($result->count() === 0) {
            return false;
        } else {
            return true;
        }
    }

    // returns true or false if user is a trainer for specified gatekeeper
    public function is_trainer($gatekeeper_id)
    {
        $result = $this->hasOne(TeamAssignment::class)->where(['team_role' => 'trainer', 'gatekeeper_id' => $gatekeeper_id]);
        if ($result->count() === 0) {
            return false;
        } else {
            return true;
        }
    }

    public function is_maintainer($gatekeeper_id)
    {
        $result = $this->hasOne(TeamAssignment::class)->where(['team_role' => 'maintainer', 'gatekeeper_id' => $gatekeeper_id]);
        if ($result->count() === 0) {
            return false;
        } else {
            return true;
        }
    }

    // returns training requests (past or present)
    public function training_requests($status = 'all')
    {
        if ($status == 'all') {
            return TeamRequest::where(['user_id' => \Auth::user()->id, 'request_type' => 'training'])->orderby('created_at', 'desc')->get();
        } elseif ($status == 'history') {
            return TeamRequest::where('status', '!=', 'new')->where(['user_id' => \Auth::user()->id, 'request_type' => 'training'])->orderby('updated_at', 'desc')->get();
        } else {
            return TeamRequest::where(['user_id' => \Auth::user()->id, 'request_type' => 'training', 'status' => $status])->orderby('created_at', 'desc')->get();
        }
    }

    public function add_authorization($gatekeeper_id)
    {
        Authorization::create([
            'user_id' => $this->id,
            'gatekeeper_id' => $gatekeeper_id,
        ]);
    }

    // can the user program the system?
    public function is_admin()
    {
        if ($this->acl == 'admin') {
            return true;
        } else {
            return false;
        }
    }

    // can the user program keys?
    public function is_keyadmin()
    {
        if ($this->acl == 'keyadmin') {
            return true;
        } else {
            return false;
        }
    }

    // is member a lead of specifed team?
    public function is_team_lead($team_id)
    {
        $result = TeamAssignment::where(['user_id' => $this->id, 'team_id' => $team_id, 'team_role' => 'lead'])->get();
        if (count($result) > 0) {
            return true;
        } else {
            return false;
        }
    }

    // returns all teams the user is part of
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'team_assignments', 'user_id');
    }

    public function has_role($role_id)
    {
        if (count($this->roles()->where('role_id', $role_id)->get()) > 0) {
            return true;
        } else {
            return false;
        }
    }

    /**
     * This method should have been a relationship THROUGH `user_roles` to the `roles` table.
     * The $relational parameter has been introduced to switch between the old relationship, and the correct one.
     * TODO: refactor all instances of the old relationship, then remove the switch and only return the belongsToMany
     */
    public function roles($relational = false): HasMany|BelongsToMany
    {
        if ($relational) {
            return $this->belongsToMany(Role::class, 'user_roles');
        }

        return $this->hasMany(UserRole::class, 'user_id');
    }

    // check user roles to verify permissions
    public function is_allowed($object, $operation)
    {
        return DB::table('role_permissions')
            ->where('object', $object)
            ->where('operation', $operation)
            ->join('user_roles', 'user_roles.role_id', '=', 'role_permissions.role_id')
            ->where('user_roles.user_id', $this->id)
            ->exists();
    }

    /*
     * May this user change the email address, password or fobs of $other? Each of those lets someone
     * act as $other, so only if $other has no permission that this user doesn't have. The superuser
     * role counts as having every permission.
     */
    public function can_change_sign_in_of(User $other): bool
    {
        if ($this->id === $other->id || $this->is_superuser()) {
            return true;
        }

        return ! $other->is_superuser() && $other->permission_list()->diff($this->permission_list())->isEmpty();
    }

    // every permission that the user's roles grant, written as object:operation
    private function permission_list(): Collection
    {
        return RolePermission::whereIn('role_id', $this->roles()->pluck('role_id'))->get()->toBase()
            ->map(fn ($permission) => $permission->object.':'.$permission->operation);
    }

    // can the user program the system?
    public function is_superuser()
    {
        if (count($this->roles()->where('role_id', '1')->get()) > 0) {
            return true;
        } else {
            return false;
        }
    }
}
