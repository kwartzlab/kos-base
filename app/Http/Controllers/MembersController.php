<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserCert;
use App\Models\UserSkill;
use App\Models\UserSocial;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

class MembersController extends Controller
{
    // the people listed in the member directory, whose profiles every member can open
    private const DIRECTORY_STATUSES = ['active', 'hiatus'];

    /**
     * Display a listing of the resource.
     */
    public function index($view = 'default'): View
    {
        $users = User::whereIn('status', self::DIRECTORY_STATUSES)->orderby('first_preferred')->get();

        $page_title = 'Member Directory ('.count($users).')';

        return view('members.index', compact('page_title', 'users'));
    }

    // lists users with specific skill set
    public function skill($skill_id)
    {
        $skill = UserSkill::findOrFail($skill_id);

        return view('members.skill', compact('skill'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @return Response
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return Response
     */
    public function show($id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     */
    public function edit($id): View
    {
        $user = User::findOrFail($id);

        // other members see only the profiles of people in the directory; a user manager sees
        // anyone's, and everyone sees their own. Anyone else is answered as if there were no record.
        abort_unless($user->id == \Auth::id() || Gate::allows('manage-users') || in_array($user->status, self::DIRECTORY_STATUSES, true), 404);

        if ($id == \Auth::user()->id) {
            $page_title = 'My Profile';
        } else {
            $page_title = 'Member Profile';
        }

        // build existing skills list
        $skill_data = UserSkill::orderby('skill')->get();
        $ex_skills = $skill_data->unique('skill');

        $existing_skills = [];
        if ($ex_skills->count() > 0) {
            foreach ($ex_skills as $skill) {
                $existing_skills[(string) Str::uuid()] = $skill->skill;
            }
        }

        $user_skills = [];
        if (old('skills')) {
            $skills = old('skills');
            foreach ($skills as $key => $skill) {
                $user_skills[(string) Str::uuid()] = $skill;
            }
        } else {
            $skills = $user->skills()->get();
            foreach ($skills as $skill) {
                $user_skills[(string) Str::uuid()] = $skill->skill;
            }
        }

        // build social array to match the form input
        $user_socials = [];
        if (old('socials')) {
            $user_socials = old('socials');
        } else {
            $socials = $user->socials()->get();
            if (count($socials) > 0) {
                foreach ($socials as $social) {
                    $user_socials[(string) Str::uuid()] = [
                        'service' => $social['service'],
                        'profile' => $social['profile'],
                    ];
                }
            }
        }

        // build social array to match the form input
        $user_certs = [];
        if (old('certs')) {
            $user_certs = old('certs');
        } else {
            $certs = $user->certs()->get();
            if (count($certs) > 0) {
                foreach ($certs as $cert) {
                    $user_certs[(string) Str::uuid()] = [
                        'type' => $cert['type'],
                        'name' => $cert['name'],
                        'expiry_date' => $cert['expiry_date'],
                    ];
                }
            }
        }

        return view('members.edit', compact('page_title', 'user', 'existing_skills', 'user_socials', 'user_certs', 'user_skills'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  int  $id
     */
    public function update(Request $request, $id): RedirectResponse
    {
        $user = User::findOrFail($id);

        $request->validate([
            'email' => 'required|unique:users,email,'.$user->id,
            'address' => 'required',
            'city' => 'required',
            'province' => 'required',
            'postal' => 'required',
            'password' => 'confirmed',
        ]);

        // ensure we're only editing our own profiles...
        if ($user->id == \Auth::user()->id) {

            // compile socials
            if ($request->input('socials')) {
                // remove existing records
                UserSocial::where('user_id', $id)->delete();
                // add form records
                foreach ($request->input('socials') as $key => $social) {
                    if ($social['profile'] != null) {
                        $social_rec = new UserSocial([
                            'service' => $social['service'],
                            'profile' => $social['profile'],
                        ]);
                        $user->socials()->save($social_rec);
                    }
                }
            }

            // compile skills
            if ($request->input('skills')) {
                // remove existing records
                UserSkill::where('user_id', $id)->delete();
                // add form records
                foreach ($request->input('skills') as $key => $skill) {
                    $skill_rec = new UserSkill(['skill' => $skill]);
                    $user->skills()->save($skill_rec);
                }
            }

            // compile certs: change only what the form changed, so the audit log shows real changes
            // (a cert of the same type and name is kept, with its expiry date updated)
            if ($request->input('certs')) {
                DB::transaction(function () use ($request, $user) {
                    $existing = $user->certs()->get();
                    $kept = [];
                    foreach ($request->input('certs') as $cert) {
                        $match = $existing->first(fn ($rec) => ! in_array($rec->id, $kept) && $rec->type == $cert['type'] && $rec->name == $cert['name']);
                        if ($match != null) {
                            $match->expiry_date = $cert['expiry_date'];
                            $match->save();
                            $kept[] = $match->id;
                        } else {
                            $user->certs()->save(new UserCert([
                                'type' => $cert['type'],
                                'name' => $cert['name'],
                                'expiry_date' => $cert['expiry_date'],
                            ]));
                        }
                    }
                    $existing->whereNotIn('id', $kept)->each->delete();
                });
            }

            $user->pronouns = $request->input('pronouns');
            $user->email = $request->input('email');
            $user->phone = $request->input('phone');
            $user->address = $request->input('address');
            $user->city = $request->input('city');
            $user->province = $request->input('province');
            $user->postal = $request->input('postal');

            if ($request->input('password')) {
                $user->password = Hash::make($request->input('password'));
            }

            $user->save();
            $message = 'Profile updated successfully.';
            if ($request->input('password')) {
                $message .= ' Password changed.';
            }

            return redirect('/members/'.$user->id.'/profile')->with('success', $message);
        } else {
            $message = 'You do not have access to that resource.';

            return redirect('/')->with('error', $message);
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return Response
     */
    public function destroy($id)
    {
        //
    }
}
