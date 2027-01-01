<?php

namespace App\Http\Controllers;

use App\Mail\SlackInvite;
use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\Key;
use App\Models\User;
use App\Models\UserFlag;
use App\Models\UserStatus;
use App\Traits\UserStatusTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UsersController extends Controller
{
    use UserStatusTrait;

    /**
     * Display a listing of the resource.
     */
    public function index($filter = 'active'): View
    {
        $user_status = config('kwartzlabos.user_status');

        // make sure we have a valid filter
        if ((! isset($user_status[$filter])) && ($filter != 'all')) {
            $filter = 'active';
        }

        if ($filter == 'all') {
            $users = User::orderby('first_preferred')->get();
        } else {
            $users = User::where('status', $filter)->orderby('first_preferred')->get();
        }

        // Add All to status options (for filtering purposes)
        $user_status = ['all' => ['name' => 'All']] + $user_status;

        return view('users.index', compact('users', 'filter', 'user_status'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {

        // See if we have an form designated as a new user application and redirect if needed
        $form = Form::where('special_form', 'new_user_app')->where('status', '!=', 'disabled')->first();
        if ($form != null) {
            \Session::flash('skip_individual_errors', 1);
            $form_fields = json_decode($form->fields);

            return view('forms.show', compact('form', 'form_fields'));
        }

        return redirect('/')->with('error', 'No membership application form is open.');
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     */
    public function edit($id): View
    {
        $user = User::findOrFail($id);

        // less messy to deal with an array than the direct config values
        $user_status = config('kwartzlabos.user_status');

        return view('users.edit', compact('user', 'user_status'));
    }

    // (ajax) checks an email address and returns user data if it exists (used in new user process for returning users)
    public function check_attributes(Request $request): JsonResponse
    {
        if ($request->has('email')) {
            $user = User::where('email', $request->input('email'))->first();
        } elseif ($request->has('first_name') || $request->has('last_name')) {
            $user = User::where(['first_name' => $request->input('first_name'), 'last_name' => $request->input('last_name')])->first();
        }

        if ($user != null) {
            $response = [
                'user_id' => $user->id,
                'name' => $user->get_name(),
                'photo' => $user->photo,
                'status' => $user->last_status()->get()->first()->status,
            ];

            return response()->json($response);
        }

        return response()->json(['user_id' => 0]);
    }

    // adds or modifies a user status update
    public function update_status(Request $request, $id): JsonResponse
    {
        $user = User::findOrFail($id);

        if ($request->isMethod('post')) {
            if (! $request->has('status_type')) {
                abort(403);
            }

            // refuse status types the switch below does not handle, so nothing is silently skipped
            if (! in_array($request->input('status_type'), ['active', 'inactive', 'inactive-abandoned', 'inactive-in-memoriam', 'hiatus', 'suspended', 'terminated', 'applicant-abandoned', 'applicant-denied'])) {
                abort(422);
            }

            // create new status update
            $status = new UserStatus([
                'user_id' => $user->id,
                'updated_by' => \Auth::user()->id,
                'created_at' => $request->input('effective_date'),
                'updated_at' => date('Y-m-d'),
            ]);
            if ($request->filled('note') && $request->input('status_type') !== 'hiatus') {
                $status->note = $request->input('note');
            }

            switch ($request->input('status_type')) {
                case 'active':
                    $oldStatus = $user->status;

                    $status->status = 'active';
                    $status->save();

                    if (in_array($oldStatus, UserStatus::STATUSES_TO_ACTIVE_SEND_INVITES)) {
                        if (config('services.slack.auto_invite.enabled')) {
                            Mail::send(new SlackInvite($user));
                        }
                    }

                    break;
                case 'inactive':
                    $status->status = 'inactive';
                    $status->save();
                    break;
                case 'inactive-abandoned':
                    $status->status = 'inactive-abandoned';
                    $status->save();
                    break;
                case 'inactive-in-memoriam':
                    $status->status = 'inactive-in-memoriam';
                    $status->save();
                    break;
                case 'hiatus':
                    // create both the hiatus record and the active record for when hiatus is over
                    $status->status = 'hiatus';
                    $status->save();
                    $endingNote = 'Ending Hiatus';
                    if ($request->filled('note')) {
                        $endingNote .= ' - '.$request->input('note');
                    }
                    $status_end = new UserStatus([
                        'user_id' => $user->id,
                        'updated_by' => \Auth::user()->id,
                        'status' => 'active',
                        'note' => $endingNote,
                        'created_at' => $request->input('effective_date_ending'),
                        'updated_at' => date('Y-m-d'),
                    ]);
                    $status_end->save(['timestamps' => false]);
                    break;
                case 'suspended':
                    $status->status = 'suspended';
                    $status->save();
                    break;
                case 'terminated':
                    $status->status = 'terminated';
                    $status->save();
                    break;
                case 'applicant-abandoned':
                    $status->status = 'applicant-abandoned';
                    $status->save();
                    break;
                case 'applicant-denied':
                    $status->status = 'applicant-denied';
                    $status->save();
                    break;
            }
        } elseif ($request->isMethod('delete')) {
            // find & delete status update
            if ($request->has('status_id')) {
                $status = UserStatus::find($request->input('status_id'));

                // ensure this update is related to supplied user and was not created by kOS (not deletable)
                if (($status != null) && ($status->user_id == $user->id) && ($status->updated_by > 0)) {
                    $status->delete();
                } else {
                    return response()->json(['error' => 'error']);
                }
            } else {
                return response()->json(['error' => 'error']);
            }
        }

        // force a check to ensure user's current status is still up to date
        $this->check_current_userstatus($user);

        return response()->json(['ok' => 'ok']);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  int  $id
     */
    public function update(Request $request, $id)
    {
        if (Gate::allows('manage-users')) {
            $user = User::findOrFail($id);

            $request->validate([
                'first_name' => 'required',
                'last_name' => 'required',
                'first_preferred' => 'required',
                'last_preferred' => 'required',
                'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
                // The address columns cannot be null; blank fields arrive as null.
                'address' => 'required',
                'city' => 'required',
                'province' => 'required',
                'postal' => 'required',
                'password' => ['nullable', 'string', 'confirmed', Password::defaults()],
            ]);

            // an email address or a password lets someone sign in as this person
            if (! Auth::user()->can_change_sign_in_of($user)) {
                $denied = 'This person has permissions that you do not have, so you cannot change their email address or password.';
                if ($request->input('email') !== $user->email) {
                    throw ValidationException::withMessages(['email' => $denied]);
                }
                if ($request->filled('password')) {
                    throw ValidationException::withMessages(['password' => $denied]);
                }
            }

            $user->first_name = $request->input('first_name');
            $user->last_name = $request->input('last_name');
            $user->first_preferred = $request->input('first_preferred');
            $user->last_preferred = $request->input('last_preferred');
            $user->pronouns = $request->input('pronouns');
            $user->email = $request->input('email');
            $user->phone = $request->input('phone');
            $user->address = $request->input('address');
            $user->city = $request->input('city');
            $user->province = $request->input('province');
            $user->postal = $request->input('postal');
            $user->notes = $request->input('notes');

            // if password was submitted, change it
            if ($request->input('password') != null) {
                $user->password = Hash::make($request->input('password'));
            }

            $user->save();

            $message = 'User updated successfully.';
            if ($request->input('password') != null) {
                $message .= ' Password changed.';
            }

            return redirect('/users/'.$user->id.'/edit')->with('success', $message);
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     */
    public function destroy($id)
    {
        if (Gate::allows('manage-users')) {
            $user = User::findOrFail($id);

            request()->validate([
                'confirm' => 'required',
            ]);

            if ($id == \Auth::user()->id) {
                $message = 'Cannot delete yourself.';

                return redirect('/users')->with('error', $message);
            } else {
                if ($user->status == 'applicant') {

                    // remove the application and the user, one record at a time so each removal
                    // is written to the audit log; all or nothing
                    DB::transaction(function () use ($user) {
                        FormSubmission::where(['user_id' => $user->id, 'special_form' => 'new_user_app'])->get()->each->delete();
                        $user->delete();
                    });

                    $message = 'User & application form deleted.';

                    return redirect('/users')->with('success', $message);
                } else {
                    $message = 'Only applicants can be deleted.';

                    return redirect('/users/'.$user->id.'/edit')->with('error', $message);
                }
            }
        }
    }

    // toggles a user flag
    public function toggle_flag($user_id, $flag): JsonResponse
    {

        $user = User::findOrFail($user_id);

        // ensure specified flag exists
        if (! array_key_exists($flag, config('kwartzlabos.user_flags'))) {
            abort(404);
        } else {

            // check specified flag and toggle it
            if ($user->flags->contains('flag', $flag)) {
                // fobs can always be disabled, but turning them on again follows the rule for changing them
                abort_if($flag === UserFlag::FLAG_KEYS_DISABLED && ! Auth::user()->can_change_sign_in_of($user), 403);

                $user->flags()->where('flag', $flag)->get()->each->delete();
            } else {
                $flag = new UserFlag(['flag' => $flag]);
                $user->flags()->save($flag);
            }

            return response()->json(['status' => 'OK']);
        }
    }

    // delete single key
    public function destroy_key($user_id, $key_id): RedirectResponse
    {
        $user = User::findOrFail($user_id);
        abort_unless(Auth::user()->can_change_sign_in_of($user), 403);

        $key = Key::where(['id' => $key_id, 'user_id' => $user_id])->firstOrFail();
        $key->delete();

        $message = 'Key deleted successfully.';

        return redirect('/users/'.$user_id.'/edit')->with('success', $message);
    }
}
