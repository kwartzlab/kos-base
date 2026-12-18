<?php

namespace App\Http\Controllers;

use App\Models\Authorization;
use App\Models\Gatekeeper;
use App\Models\Team;
use App\Models\TeamAssignment;
use App\Models\TeamRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class TeamsController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): View
    {

        // get teams user belongs to
        $my_teams = \Auth::user()->teams()->get();
        $my_teams = $my_teams->unique();

        $teams = Team::all();

        $other_teams = [];
        $team_roles = config('kwartzlabos.team_roles');

        return view('teams.index', compact('my_teams', 'teams', 'team_roles'));
    }

    /**
     * Manages teams (admin)
     *
     * @return Response
     */
    public function manage()
    {
        if (\Auth::user()->can('manage-teams')) {
            $teams = Team::orderby('name')->get();
            $team_assignments = TeamAssignment::where('status', 'new')->orderby('gatekeeper_id')->get();

            return view('teams.manage', compact('teams', 'team_assignments'));
        } else {
            $message = 'You do not have access to that resource.';

            return redirect('/')->with('error', $message);
        }
    }

    // Team dashboard
    public function dashboard($team_id)
    {
        $team = Team::findOrFail($team_id);

        // ensure user is a member of team or a teams manager
        if (($team->is_member()) || (\Auth::user()->can('manage-teams'))) {
            $team_roles = config('kwartzlabos.team_roles');

            $team_members = $team->members()->get();
            $team_members = $team_members->unique('id')->sortBy('first_preferred');

            return view('teams.dashboard', compact('team', 'team_roles', 'team_members'));
        }

        // not a member of the team, nor a teams manager
        abort(403);
    }

    /**
     * Send training requests & view past requests
     *
     * Not reachable: members asking for training is turned off until the training request
     * feature is finished. training() and training_request() have no routes.
     */
    public function training(): View
    {
        $gatekeepers = Gatekeeper::where('status', 'enabled')->orderby('name')->get();
        $request_status = config('kwartzlabos.team_request_status');

        return view('teams.training', compact('gatekeepers', 'request_status'));
    }

    /**
     * Send training requests & view past requests
     *
     * @return Response
     */
    public function training_request($gatekeeper)
    {
        // an id that doesn't exist is "not found"; a disabled tool gets the message below
        Gatekeeper::findOrFail($gatekeeper);
        $gatekeeper_requested = Gatekeeper::where(['status' => 'enabled', 'id' => $gatekeeper])->first();
        if (! $gatekeeper_requested == null) {
            $team = $gatekeeper_requested->team()->first();
            // check if request has already been submitted
            $request = TeamRequest::whereNotIn('status', ['cancelled', 'failed'])->where(['request_type' => 'training', 'user_id' => \Auth::user()->id, 'gatekeeper_id' => $gatekeeper_requested->id])->first();
            if ($request == null) {      // save request
                if ($team == null) {
                    $team_id = 0;
                } else {
                    $team_id = $team->id;
                }
                TeamRequest::create([
                    'request_type' => 'training',
                    'status' => 'new',
                    'user_id' => \Auth::user()->id,
                    'team_id' => $team_id,
                    'gatekeeper_id' => $gatekeeper_requested->id,
                ]);

                return response()->json(['status' => 'success', 'message' => 'Request Sent']);
            } else {                        // request already exists
                return response()->json(['status' => 'error', 'message' => 'Request already exists.']);
            }
        } else {
            $message = 'Unknown Gatekeeper.';

            return redirect('/teams/training')->with('error', $message);
        }
    }

    // is the current user an approved trainer for the gatekeeper this training request is for?
    private function is_trainer_for_request($training_request)
    {
        if ($training_request == null) {
            return false;
        }

        $gatekeeper = $training_request->gatekeeper()->first();

        return ($gatekeeper != null) && ($gatekeeper->is_active_trainer());
    }

    // may the current user edit this team? (team managers, or a lead of this team)
    private function can_edit_team($team)
    {
        return ($team != null) && ((\Auth::user()->can('manage-teams')) || ($team->is_lead()));
    }

    public function training_cancel($request_id): JsonResponse
    {
        $training_request = TeamRequest::findOrFail($request_id);

        // only a trainer for the gatekeeper; members cancelling their own requests is turned off
        // with the rest of member training requests
        if ($this->is_trainer_for_request($training_request)) {
            $training_request->status = 'cancelled';
            $training_request->save();

            return response()->json(['status' => 'success', 'message' => 'Request Cancelled']);
        } else {
            return response()->json(['status' => 'error']);
        }
    }

    public function training_pass($request_id): JsonResponse
    {
        $training_request = TeamRequest::findOrFail($request_id);

        // only an approved trainer for the gatekeeper may pass a request (never the requester themselves)
        if ($this->is_trainer_for_request($training_request)) {
            $training_request->status = 'completed';
            $training_request->save();

            $gatekeeper = $training_request->gatekeeper()->first();

            // Authorize user for gatekeepers
            $authorization = Authorization::where(['gatekeeper_id' => $gatekeeper->id, 'user_id' => $training_request->user_id])->get();
            if (count($authorization) == 0) {
                $authorization = Authorization::create([
                    'user_id' => $training_request->user_id,
                    'gatekeeper_id' => $gatekeeper->id,
                ]);
            }

            return response()->json(['status' => 'success', 'message' => 'Request Complete']);
        } else {
            return response()->json(['status' => 'error']);
        }
    }

    public function training_fail($request_id): JsonResponse
    {
        $training_request = TeamRequest::findOrFail($request_id);

        // only an approved trainer for the gatekeeper may fail a request
        if ($this->is_trainer_for_request($training_request)) {
            $training_request->status = 'failed';
            $training_request->save();

            return response()->json(['status' => 'success', 'message' => 'Request Complete']);
        } else {
            return response()->json(['status' => 'error']);
        }
    }

    public function requests($team_id, $request_type)
    {
        $team = Team::findOrFail($team_id);

        if ($request_type == 'training') {
            // ensure user is a trainer for this team. A trainer still awaiting approval may see the
            // list of requests, but the page only offers the action buttons to an approved trainer.
            if (($team->is_trainer()) || ($team->is_lead())) {
                $gatekeepers = $team->gatekeepers()->where('status', 'enabled')->orderby('name')->get();
                $request_status = config('kwartzlabos.team_request_status');

                return view('teams.requests', compact('team', 'gatekeepers', 'request_status'));
            } else {
                $message = 'You are not a trainer on that team.';

                return redirect('/teams')->with('error', $message);
            }
        }

        // only training requests have a page (maintenance requests were never built)
        abort(404);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function create()
    {
        if (\Auth::user()->can('manage-teams')) {
            // get all users
            $user_list = [];
            foreach (User::where('status', 'active')->orderby('first_preferred')->get() as $user) {
                $user_list[$user->id] = $user->get_name();
            }

            return view('teams.create', ['user_list' => $user_list]);
        } else {
            $message = 'You do not have access to that resource.';

            return redirect('/')->with('error', $message);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|unique:teams',
        ]);

        if (\Auth::user()->can('manage-teams')) {
            // save team
            $team = Team::create([
                'name' => $request->input('name'),
                'description' => $request->input('description'),
            ]);

            $team_assignments = [];
            // add selected users to team roles
            foreach (config('kwartzlabos.team_roles') as $team_role => $team_data) {
                // only allow team leads to be changed by team managers
                if (($team_data['is_admin']) && (\Auth::user()->can('manage-teams')) || (! $team_data['is_admin'])) {
                    // prevent trainers and maintainers from being assigned (requires approval and gatekeeper assignment)
                    if ((! $team_data['is_trainer']) && (! $team_data['is_maintainer'])) {
                        $team_array = $request->input($team_role);
                        if ($team_array != null) {
                            foreach ($team_array as $key => $user_id) {
                                $team_assignments[] = [
                                    'user_id' => $user_id,
                                    'team_role' => $team_role,
                                    'team_id' => $team->id,
                                ];
                            }
                        }
                    }
                }
            }

            // add team assignments
            $team->assignments()->createMany($team_assignments);

            $message = 'Team created successfully.';

            return redirect('/teams/'.$team->id.'/edit')->with('success', $message);
        }
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     */
    public function show($id)
    {
        $team = Team::findOrFail($id);

        $team_roles = config('kwartzlabos.team_roles');

        return view('teams.show', compact('team', 'team_roles'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return Response
     */
    public function edit($id)
    {
        $team = Team::findOrFail($id);

        if (! $this->can_edit_team($team)) {
            $message = 'You do not have access to that resource.';

            return redirect('/teams')->with('error', $message);
        }

        // get all users
        $user_list = [];
        foreach (User::where('status', 'active')->orderby('first_preferred')->get() as $user) {
            $user_list[$user->id] = $user->get_name();
        }

        // get team assignments and build array for dropdowns
        $team_assignments = [];
        foreach (config('kwartzlabos.team_roles') as $team_role => $team_data) {
            if (old($team_role) != null) {
                foreach (old($team_role) as $key => $user_id) {
                    $team_assignments[$team_role][] = $user_id;
                }
            } else {
                foreach ($team->assignments()->get() as $team_assignment) {
                    if ($team_assignment->team_role == $team_role) {
                        $team_assignments[$team_role][] = $team_assignment->user_id;
                    }
                }
            }
        }

        return view('teams.edit', compact('team', 'team_assignments', 'user_list'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  int  $id
     */
    public function update(Request $request, $id): RedirectResponse
    {
        // load existing record
        $team = Team::findOrFail($id);

        if (! $this->can_edit_team($team)) {
            $message = 'You do not have access to that resource.';

            return redirect('/teams')->with('error', $message);
        }

        $request->validate([
            'name' => 'required',
        ]);

        $team->name = $request->input('name');
        $team->description = $request->input('description');

        // save Team changes
        $team->save();

        // the edit form lists only active members, so only their roles can be changed here; roles of
        // anyone else (on hiatus, suspended, former members) are left alone
        $listed = User::where('status', 'active')->pluck('id')->all();

        // process team assignment changes
        foreach (config('kwartzlabos.team_roles') as $team_role => $team_data) {
            // only allow team leads to be changed by team managers. The edit form does not show the
            // lead field to anyone else, so skipping it here also stops a lead's save from removing every lead.
            if (($team_data['is_admin']) && (! \Auth::user()->can('manage-teams'))) {
                continue;
            }

            // prevent trainers and maintainers from being assigned (requires approval and gatekeeper assignment)
            if ((! $team_data['is_trainer']) && (! $team_data['is_maintainer'])) {
                if ($request->has($team_role)) {
                    // go through existing records and add/update based on the form input
                    foreach ($request->input($team_role) as $key => $user_id) {
                        if (TeamAssignment::where(['user_id' => $user_id, 'team_role' => $team_role, 'team_id' => $team->id])->count() == 0) {
                            $team->assignments()->create(['user_id' => $user_id, 'team_role' => $team_role, 'team_id' => $team->id]);
                        }
                        // find all relevant assignments and delete those which aren't in the form input
                        $role_members = $team->role_members($team_role)->get();
                        foreach ($role_members as $role_member) {
                            if (in_array($role_member['user_id'], $listed) && ! in_array($role_member['user_id'], $request->input($team_role))) {
                                $role_member->delete();
                            }
                        }
                    }
                } else {
                    // if there's no array, remove any remaining assigned members
                    $role_members = $team->role_members($team_role)->get();
                    if ($role_members != false) {
                        foreach ($role_members as $role_member) {
                            if (in_array($role_member['user_id'], $listed)) {
                                $role_member->delete();
                            }
                        }
                    }
                }
            }
        }

        $message = 'Team updated successfully.';

        return redirect('/teams/'.$team->id.'/edit')->with('success', $message);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     */
    public function destroy($id): JsonResponse
    {
        if (\Gate::allows('manage-teams')) {
            $team = Team::findOrFail($id);

            // remove team ID from any associated gatekeepers
            $gatekeepers = $team->gatekeepers()->get();
            foreach ($gatekeepers as $gatekeeper) {
                $gatekeeper->team_id = 0;
                $gatekeeper->save();
            }

            // only remove the assignments that aren't gatekeeper-specific (eg trainers, maintainers)
            $assignments = $team->assignments()->get();
            foreach ($assignments as $assignment) {
                if ($assignment->gatekeeper_id == 0) {
                    $assignment->delete();
                } else {
                    $assignment->team_id = 0;
                    $assignment->save();
                }
            }

            $team->delete();
            session(['message' => 'Team deleted successfully.']);

            return response()->json(['status' => 'success', 'message' => 'Team Deleted']);
        } else {                        // request already exists
            return response()->json(['status' => 'error', 'message' => 'Cannot Delete Team']);
        }
    }
}
