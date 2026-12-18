<?php

namespace App\Http\Controllers;

use App\Models\Authorization;
use App\Models\Gatekeeper;
use App\Models\GatekeeperStatus;
use App\Models\Team;
use App\Models\TeamAssignment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class GatekeepersController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return Response
     */
    public function index()
    {
        if (\Gate::allows('manage-gatekeepers')) {
            // disabled gatekeepers are listed separately, below the ones in use
            [$gatekeepers, $disabled] = Gatekeeper::orderby('name')->get()->partition(fn ($gatekeeper) => $gatekeeper->status == 'enabled');

            return view('gatekeeper.index', compact('gatekeepers', 'disabled'));
        } else {
            $message = 'You do not have access to that resource.';

            return redirect('/')->with('error', $message);
        }
    }

    // generates a pseudo-random authentication key for gatekeeper devices
    public function generate_auth_key()
    {
        $characters = 'abcdefghijklmnopqrstuvwxyz0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

        $string = '';
        $max = strlen($characters) - 1;
        for ($i = 0; $i < 32; $i++) {
            $string .= $characters[mt_rand(0, $max)];
        }

        return $string;
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function create()
    {
        if (\Gate::allows('manage-gatekeepers')) {

            // generate auth key
            $auth_key = $this->generate_auth_key();

            // set up teams dropdown
            $teams = Team::orderby('name')->get();
            if (old('team_id')) {
                $selected_team = old('team_id');
            } else {
                $selected_team = 0;
            }

            // grab list of gatekeepers (for shared auth field)
            $gatekeepers = Gatekeeper::where(['status' => 'enabled', 'is_default' => '0'])->where('type', '!=', 'training')->orderby('name')->get();
            if (old('shared_auth')) {
                $shared_auth = old('shared_auth');
            } else {
                $shared_auth = 0;
            }

            $page_title = 'Add Gatekeeper';

            return view('gatekeeper.create', compact('page_title', 'auth_key', 'teams', 'selected_team', 'shared_auth', 'gatekeepers'));
        } else {
            $message = 'You do not have access to that resource.';

            return redirect('/')->with('error', $message);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        if (\Gate::allows('manage-gatekeepers')) {
            $request->validate([
                'name' => 'required|unique:gatekeepers',
                'auth_key' => 'required',
            ]);

            if ($request->input('is_default') == 'on') {
                $is_default = 1;
            } else {
                $is_default = 0;
            }

            Gatekeeper::create([
                'name' => $request->input('name'),
                'status' => $request->input('status'),
                'type' => $request->input('type'),
                'is_default' => $is_default,
                'auth_key' => $request->input('auth_key'),
                'shared_auth' => $request->input('shared_auth'),
                'team_id' => $request->input('team_id'),
                'wiki_page' => $request->input('wiki_page'),
            ]);

            $message = 'Gatekeeper added successfully.';

            return redirect('/gatekeepers')->with('success', $message);
        } else {
            $message = 'You do not have access to that resource.';

            return redirect('/')->with('error', $message);
        }
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     */
    public function show($id)
    {
        $gatekeeper = Gatekeeper::findOrFail($id);

        if ($gatekeeper != null) {
            $active_users = User::where('status', 'active')->orderby('first_preferred')->get();
            $authorizations = [];
            $authorization_source_gatekeeper = null;

            if ($gatekeeper->is_default != 1) {
                $authorization_gatekeeper_id = $gatekeeper->id;
                // Saw this was used in other places; don't think any of our tools use it
                if ($gatekeeper->shared_auth != 0) {
                    $authorization_gatekeeper_id = $gatekeeper->shared_auth;
                    $authorization_source_gatekeeper = Gatekeeper::find($gatekeeper->shared_auth);
                }

                $authorizations = Authorization::with('user')
                    ->where('gatekeeper_id', $authorization_gatekeeper_id)
                    ->whereHas('user', function ($query) {
                        $query->where('status', 'active');
                    })->get();

            }

            return view('gatekeeper.show', compact('gatekeeper', 'authorizations', 'active_users', 'authorization_source_gatekeeper'));
        }
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return Response
     */
    public function edit($id)
    {
        if (\Gate::allows('manage-gatekeepers')) {
            $gatekeeper = Gatekeeper::findOrFail($id);

            // get all users who are not yet authorized
            $user_ids = [];
            foreach (User::where('status', 'active')->orderby('first_preferred')->get() as $user) {
                if ($user->is_trainer($id) === false) {
                    $user_ids[$user->id] = $user->get_name();
                }
            }

            // set up teams dropdown
            $teams = Team::orderby('name')->get();
            if (old('team_id')) {
                $selected_team = old('team_id');
            } else {
                $selected_team = $gatekeeper->team_id;
            }

            // grab list of gatekeepers (for shared auth field)
            $gatekeepers = Gatekeeper::where(['status' => 'enabled', 'is_default' => '0'])->where('type', '!=', 'training')->where('id', '!=', $gatekeeper->id)->orderby('name')->get();
            if (old('shared_auth')) {
                $shared_auth = old('shared_auth');
            } else {
                $shared_auth = $gatekeeper->shared_auth;
            }

            $has_swipe_history = $gatekeeper->authentications()->exists();

            return view('gatekeeper.edit', compact('gatekeeper', 'user_ids', 'teams', 'selected_team', 'shared_auth', 'gatekeepers', 'has_swipe_history'));
        } else {
            $message = 'You do not have access to that resource.';

            return redirect('/')->with('error', $message);
        }
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  int  $id
     */
    public function update(Request $request, $id): RedirectResponse
    {
        if (\Gate::allows('manage-gatekeepers')) {
            $gatekeeper = Gatekeeper::findOrFail($id);

            $request->validate([
                'name' => 'required',
            ]);

            if ($request->has('is_default')) {
                $is_default = 1;
            } else {
                $is_default = 0;
            }

            // if team was changed, update gatekeeper-specific team assignments
            if ($gatekeeper->team_id != $request->input('team_id')) {
                $assignments = TeamAssignment::where('gatekeeper_id', $gatekeeper->id)->get();
                if ($assignments != null) {
                    foreach ($assignments as $assignment) {
                        $assignment->team_id = $request->input('team_id');
                        $assignment->save();
                    }
                }
            }

            $gatekeeper->name = $request->input('name');
            $gatekeeper->status = $request->input('status');
            $gatekeeper->type = $request->input('type');
            $gatekeeper->is_default = $is_default;
            $gatekeeper->team_id = $request->input('team_id');
            $gatekeeper->shared_auth = $request->input('shared_auth');
            $gatekeeper->wiki_page = $request->input('wiki_page');

            if (request('auth_key') == null) {
                $gatekeeper->auth_key = $this->generate_auth_key();
            } else {
                $gatekeeper->auth_key = request('auth_key');
            }

            $gatekeeper->save();
            $message = 'Gatekeeper updated successfully.';
            if ($request->input('auth_key') == null) {
                $message .= ' Authentication key changed - update your gatekeeper configuration accordingly.';
            }

            return redirect('/gatekeepers/'.$gatekeeper->id.'/edit')->with('success', $message);
        } else {
            $message = 'You do not have access to that resource.';

            return redirect('/')->with('error', $message);
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     */
    public function destroy($id): RedirectResponse
    {
        if (\Gate::allows('manage-gatekeepers')) {
            $gatekeeper = Gatekeeper::findOrFail($id);

            // the swipe history is the record of who used the tool, so a gatekeeper that has any
            // is disabled rather than deleted
            if ($gatekeeper->authentications()->exists()) {
                return redirect('/gatekeepers/'.$gatekeeper->id.'/edit')->with('error', "This gatekeeper has swipe history and can't be deleted. Disable it instead.");
            }

            request()->validate([
                'confirm' => 'required',
            ]);

            // one record at a time, so each removal is written to the audit log; all or nothing
            DB::transaction(function () use ($gatekeeper) {
                // its authorizations and gatekeeper-specific team assignments (eg trainers, maintainers)
                Authorization::where('gatekeeper_id', $gatekeeper->id)->get()->each->delete();
                TeamAssignment::where('gatekeeper_id', $gatekeeper->id)->get()->each->delete();

                // current status info (not audited: it is overwritten on every sync)
                GatekeeperStatus::where('gatekeeper_id', $gatekeeper->id)->delete();

                $gatekeeper->delete();
            });

            $message = 'Gatekeeper deleted successfully.';

            return redirect('/gatekeepers')->with('success', $message);
        } else {
            $message = 'You do not have access to that resource.';

            return redirect('/')->with('error', $message);
        }
    }

    // approves / rejects gatekeeper-related team assignments
    public function assignments($request_action, $request_id): JsonResponse
    {
        if (\Gate::allows('manage-teams')) {
            switch ($request_action) {
                case 'approve':
                    $assignment = TeamAssignment::findOrFail($request_id);
                    if ($assignment != null) {
                        $assignment->status = 'active';
                        $assignment->approved_by = \Auth::user()->id;
                        $assignment->save();

                        return response()->json(['status' => 'success', 'message' => 'Request Approved']);
                    }
                    break;
                case 'remove':
                    $assignment = TeamAssignment::findOrFail($request_id);
                    if ($assignment != null) {
                        $assignment->delete();

                        return response()->json(['status' => 'success', 'message' => 'Request Removed']);
                    }
                    break;
                default:
                    abort(404);
            }
        }

        return response()->json(['status' => 'error', 'message' => 'Error Approving Request']);
    }

    // assign trainer to gatekeeper
    public function add_trainer($gatekeeper_id, $user_id): JsonResponse
    {

        // get gatekeeper ID from request
        $gatekeeper = Gatekeeper::findOrFail($gatekeeper_id);
        User::findOrFail($user_id);

        $team = $gatekeeper->team()->first();
        if ($team == null) {
            $has_team = false;
            $team_id = 0;
            $trainer_status = 'active';
        } else {
            $has_team = true;
            $team_id = $team->id;
        }

        if (config('kwartzlabos.team_roles.trainer.approval_required')) {
            $trainer_status = 'new';
        } else {
            $trainer_status = 'active';
        }

        // ensure user actually has access
        if ((\Gate::allows('manage-gatekeepers')) || (($has_team) && ($team->is_lead()))) {
            TeamAssignment::create([
                'user_id' => $user_id,
                'team_id' => $team_id,
                'team_role' => 'trainer',
                'gatekeeper_id' => $gatekeeper_id,
                'status' => $trainer_status,
            ]);

            return response()->json(['status' => 'success', 'message' => 'Trainer Added Successfully']);
        }

        return response()->json(['status' => 'error', 'message' => 'Error Adding Trainer']);
    }

    // delete trainer from gatekeeper
    public function remove_trainer($gatekeeper_id, $trainer_id): JsonResponse
    {

        // get gatekeeper ID from request
        $gatekeeper = Gatekeeper::findOrFail($gatekeeper_id);

        $team = $gatekeeper->team()->first();
        if ($team == null) {
            $has_team = false;
        } else {
            $has_team = true;
        }

        // ensure user actually has access
        if ((\Gate::allows('manage-gatekeepers')) || (($has_team) && ($team->is_lead()))) {
            $trainer = TeamAssignment::where(['user_id' => $trainer_id, 'gatekeeper_id' => $gatekeeper_id, 'team_role' => 'trainer'])->firstOrFail();
            $trainer->delete();

            return response()->json(['status' => 'success', 'message' => 'Trainer Removed']);
        }

        return response()->json(['status' => 'error', 'message' => 'Error Removing Trainer']);
    }

    // assign maintainer to gatekeeper
    public function add_maintainer($gatekeeper_id, $user_id): JsonResponse
    {

        // get gatekeeper ID from request
        $gatekeeper = Gatekeeper::findOrFail($gatekeeper_id);
        User::findOrFail($user_id);

        $team = $gatekeeper->team()->first();
        if ($team == null) {
            $has_team = false;
            $team_id = 0;
            $trainer_status = 'active';
        } else {
            $has_team = true;
            $team_id = $team->id;
            if (config('kwartzlabos.team_roles.maintainer.approval_required')) {
                $trainer_status = 'new';
            } else {
                $trainer_status = 'active';
            }
        }

        // ensure user actually has access
        if ((\Gate::allows('manage-gatekeepers')) || (($has_team) && ($team->is_lead()))) {
            TeamAssignment::create([
                'user_id' => $user_id,
                'team_id' => $team_id,
                'team_role' => 'maintainer',
                'gatekeeper_id' => $gatekeeper_id,
                'status' => $trainer_status,
            ]);

            return response()->json(['status' => 'success', 'message' => 'Maintainer Added Successfully']);
        }

        return response()->json(['status' => 'error', 'message' => 'Error Adding Maintainer']);
    }

    // delete maintainer from gatekeeper
    public function remove_maintainer($gatekeeper_id, $maintainer_id): JsonResponse
    {

        // get gatekeeper ID from request
        $gatekeeper = Gatekeeper::findOrFail($gatekeeper_id);

        $team = $gatekeeper->team()->first();
        if ($team == null) {
            $has_team = false;
        } else {
            $has_team = true;
        }

        // ensure user actually has access
        if ((\Gate::allows('manage-gatekeepers')) || (($has_team) && ($team->is_lead()))) {
            $maintainer = TeamAssignment::where(['user_id' => $maintainer_id, 'gatekeeper_id' => $gatekeeper_id, 'team_role' => 'maintainer'])->firstOrFail();
            $maintainer->delete();

            return response()->json(['status' => 'success', 'message' => 'Maintainer Removed']);
        }

        return response()->json(['status' => 'error', 'message' => 'Error Removing Maintainer']);
    }

    /* User dashboard for authorizations, machine locking, etc */
    /* Open to gatekeeper managers and team members the gatekeeper is assigned to */
    public function dashboard($id)
    {
        $gatekeeper = Gatekeeper::findOrFail($id);

        if ($gatekeeper != null) {
            $team = $gatekeeper->team()->first();

            if ($team == null) {
                $has_team = false;
            } else {
                $has_team = true;
            }

            if ((\Gate::allows('manage-gatekeepers')) || (($has_team) && ($team->is_member()))) {
                $authorizations = Authorization::where('gatekeeper_id', $gatekeeper->id)->get();

                // compile user list array with additional info for dropdowns
                $all_users = [];
                foreach (User::where('status', 'active')->orderby('first_preferred')->get() as $user) {
                    $all_users[$user->id] = [
                        'name' => $user->get_name(),
                        'is_trainer' => $user->is_trainer($gatekeeper->id),
                        'is_maintainer' => $user->is_maintainer($gatekeeper->id),
                        'is_authorized' => $user->is_authorized($gatekeeper->id),
                    ];
                }

                // get heartbeat status (for display purposes)
                if ($gatekeeper->last_seen != null) {
                    $current_time = Carbon::now();
                    $last_seen = new Carbon($gatekeeper->last_seen);
                    $time_diff = intval($current_time->diffInMinutes($last_seen, true));
                    if ($time_diff > 20) {
                        $heartbeat_status = 'danger';
                    } else {
                        $heartbeat_status = 'success';
                    }
                } else {
                    $heartbeat_status = 'warning';
                }

                return view('gatekeeper.dashboard', compact('gatekeeper', 'team', 'has_team', 'authorizations', 'all_users', 'heartbeat_status'));
            }
        }

        // not a gatekeeper manager, nor a member of the team the gatekeeper belongs to
        abort(403);
    }

    // shows tool lockouts with usage information (for general users)
    public function tool_list(): View
    {
        $gatekeepers = Gatekeeper::where(['status' => 'enabled', 'type' => 'lockout'])->get();

        return view('gatekeeper.tools', compact('gatekeepers'));
    }

    // authorizes a user for a gatekeeper (bypasses training system)
    public function grant_auth(Request $request): RedirectResponse
    {

        // get gatekeeper ID from request
        $gatekeeper = Gatekeeper::find($request->input('gatekeeper_id'));

        if ($gatekeeper == null) {
            abort(404);
        }

        // ensure user actually has access: gatekeeper managers, or an approved trainer for this gatekeeper
        // (being a member of the team that owns the gatekeeper is not enough)
        if ((\Gate::allows('manage-gatekeepers')) || ($gatekeeper->is_active_trainer())) {

            // make sure authorization isn't already in there
            $authorization = Authorization::where(['gatekeeper_id' => $gatekeeper->id, 'user_id' => request('user_id')])->get();

            if (count($authorization) > 0) {
                $message = 'Authorization already exists for this gatekeeper.';
                $message_type = 'info';
            } else {
                $authorization = Authorization::create([
                    'user_id' => request('user_id'),
                    'gatekeeper_id' => $gatekeeper->id,
                ]);

                $message = 'Authorization added successfully.';
                $message_type = 'success';
            }

            return redirect('/gatekeepers/'.$gatekeeper->id.'/dashboard')->with($message_type, $message);
        }

        $message = 'You do not have access to that resource.';

        return redirect('/')->with('error', $message);
    }

    // de-authorizes a user from a gatekeeper
    public function revoke_auth($auth_id): JsonResponse
    {
        $auth_record = Authorization::findOrFail($auth_id);
        $gatekeeper = $auth_record->gatekeeper()->firstOrFail();

        if (($auth_record != null) && ($gatekeeper != null)) {
            // ensure managing user has permission to do this: gatekeeper managers, or an approved trainer
            // for this gatekeeper (being a member of the team that owns the gatekeeper is not enough)
            if ((\Gate::allows('manage-gatekeepers')) || ($gatekeeper->is_active_trainer())) {
                $auth_record->delete();

                return response()->json(['status' => 'success', 'message' => 'Auth Revoked']);
            } else {
                return response()->json(['status' => 'error']);
            }
        }

        return response()->json(['status' => 'error']);
    }

    // removes every member's authorization on a gatekeeper, one at a time so each removal is
    // written to the audit log, and all or none of them
    public function revoke_all_auth($gatekeeper_id): RedirectResponse
    {
        Gatekeeper::findOrFail($gatekeeper_id);
        DB::transaction(function () use ($gatekeeper_id) {
            Authorization::where('gatekeeper_id', $gatekeeper_id)->get()->each->delete();
        });

        return redirect('/gatekeepers/'.$gatekeeper_id.'/dashboard');
    }
}
