<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RoleController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): View
    {
        $roles = Role::orderby('name')->get();

        return view('roles.index', compact('roles'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): View
    {

        // Build permissions array for easy searching to build dropdown
        $permissions = [];
        if (old()) {
            foreach (old('acl-attributes') as $key => $acl_attribute) {
                // convert json string to array
                $acl_attribute = json_decode(str_replace('\'', '"', $acl_attribute), true);

                // determinte attribute object and operation
                $acl_object = array_keys($acl_attribute)[0];
                $acl_operation = $acl_attribute[$acl_object];

                $permissions[$acl_object.':'.$acl_operation] = 'selected';
            }
        }

        return view('roles.create', compact('permissions'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => 'required|unique:roles',
        ]);

        // save User Role
        $acl_role = Role::create([
            'name' => $request->input('name'),
            'description' => $request->input('description'),
        ]);

        if ($request->has('acl-attributes')) {
            $acl_attributes = [];
            // combine all ACL elements from form into one big json
            foreach ($request->input('acl-attributes') as $key => $acl_attribute) {
                // convert json string to array
                $acl_attribute = json_decode(str_replace('\'', '"', $acl_attribute), true);

                // determinte attribute object and operation
                $acl_object = array_keys($acl_attribute)[0];
                $acl_operation = $acl_attribute[$acl_object];

                // add attribute to permissions array
                $acl_attributes[] = [
                    'object' => $acl_object,
                    'operation' => $acl_operation,
                ];
            }

            // add role permissions
            $acl_role->permissions()->createMany($acl_attributes);
        }

        $message = 'User Role added successfully.';

        return redirect('/roles')->with('success', $message);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     */
    public function edit($id): View
    {
        $role = Role::findOrFail($id);
        $this->authorize_change($role);

        $acl_permissions = $role->permissions()->get()->toArray();

        // Build permissions array for easy searching to build dropdown
        $permissions = [];
        foreach ($acl_permissions as $key => $permission) {
            $permissions[$permission['object'].':'.$permission['operation']] = 'selected';
        }

        // Get users list unassigned to this role
        $user_list = [];
        foreach (User::where('status', 'active')->orderby('first_preferred')->get() as $user) {
            if ($user->has_role($id) === false) {
                $user_list[$user->id] = $user->get_name();
            }
        }

        // grab existing users assigned to this role
        $assigned_list = [];
        foreach (UserRole::where('role_id', $role->id)->get() as $assigned_user_role) {
            $assigned_user = User::find($assigned_user_role['user_id']);
            $assigned_list[] = [
                'name' => $assigned_user->get_name(),
                'id' => $assigned_user->id,
                'created_at' => $assigned_user_role->created_at->diffForHumans(),
            ];
        }

        return view('roles.edit', compact('role', 'permissions', 'user_list', 'assigned_list'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  int  $id
     */
    public function update(Request $request, $id): RedirectResponse
    {
        // load existing record and update
        $acl_role = Role::findOrFail($id);
        $this->authorize_change($acl_role);
        // saving a role you hold would grant yourself its new permissions
        abort_if(Auth::user()->has_role($acl_role->id) && ! Auth::user()->is_superuser(), 403);

        $request->validate([
            'name' => 'required',
        ]);

        $acl_role->name = $request->input('name');
        $acl_role->description = $request->input('description');

        // the permissions ticked on the form
        $acl_attributes = [];
        if ($request->has('acl-attributes')) {
            // combine all ACL elements from form into one big json
            foreach (request('acl-attributes') as $key => $acl_attribute) {
                // convert json string to array
                $acl_attribute = json_decode(str_replace('\'', '"', $acl_attribute), true);

                // determinte attribute object and operation
                $acl_object = array_keys($acl_attribute)[0];
                $acl_operation = $acl_attribute[$acl_object];

                // add attribute to permissions array
                $acl_attributes[] = [
                    'object' => $acl_object,
                    'operation' => $acl_operation,
                ];
            }
        }

        // save the role, and change only the permissions the form changed, so the audit log shows
        // real changes; all or nothing
        DB::transaction(function () use ($acl_role, $acl_attributes) {
            $acl_role->save();

            $wanted = collect($acl_attributes)->map(fn ($p) => $p['object'].':'.$p['operation']);
            $existing = $acl_role->permissions()->get();
            $existing->reject(fn ($p) => $wanted->contains($p->object.':'.$p->operation))->each->delete();
            $have = $existing->map(fn ($p) => $p->object.':'.$p->operation);
            foreach (collect($acl_attributes)->unique(fn ($p) => $p['object'].':'.$p['operation']) as $permission) {
                if (! $have->contains($permission['object'].':'.$permission['operation'])) {
                    $acl_role->permissions()->create($permission);
                }
            }
        });

        $message = 'User Role updated successfully.';

        return redirect('/roles/'.$acl_role->id.'/edit')->with('success', $message);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     */
    public function destroy($id): RedirectResponse
    {
        $role = Role::findOrFail($id);

        request()->validate([
            'confirm' => 'required',
        ]);

        // user trying to edit superuser role.. cheeky!
        if ($id == 1) {
            $message = 'You cannot delete the superuser role. Nice try!';

            return redirect('/roles')->with('error', $message);
        }

        // the role's permissions first, one at a time so each removal is written to the audit
        // log; all or nothing
        DB::transaction(function () use ($role) {
            $role->permissions()->get()->each->delete();
            $role->delete();
        });

        $message = 'User Role deleted successfully.';

        return redirect('/roles')->with('success', $message);
    }

    // post new trainer to gatekeeper
    public function add_user($role_id): RedirectResponse
    {
        $this->authorize_change(Role::findOrFail($role_id));
        request()->validate(['assign-user' => 'required|exists:users,id']);

        // nobody grants themselves a role, except a superuser, who already passes every check
        abort_if(request('assign-user') == Auth::id() && ! Auth::user()->is_superuser(), 403);

        // make sure trainer isn't already in there

        $assigned_user = UserRole::where(['role_id' => $role_id, 'user_id' => request('assign-user')])->get();

        if (count($assigned_user) > 0) {
            $message = 'User is already assigned to this role.';

            return redirect('/roles/'.$role_id.'/edit')->with('info', $message);
        } else {
            $assigned_user = UserRole::create([
                'user_id' => request('assign-user'),
                'role_id' => $role_id,
            ]);

            $message = 'User added successfully.';
        }

        return redirect('/roles/'.$role_id.'/edit')->with('success', $message);
    }

    // delete trainer from gatekeeper
    public function remove_user($role_id, $user_id): RedirectResponse
    {
        $this->authorize_change(Role::findOrFail($role_id));
        // one model, deleted on its own, so the removal is written to the audit log
        $assigned_user = UserRole::where(['user_id' => $user_id, 'role_id' => $role_id])->firstOrFail();

        // ensure there is at least one superuser remaining
        if ($role_id == 1) {
            $role = Role::find(1);
            if (count($role->users()->get()) < 2) {
                $message = 'Need to have at least one Superuser.';

                return redirect('/roles/'.$role_id.'/edit')->with('error', $message);
            }
        }

        $assigned_user->delete();

        $message = 'User removed successfully.';

        return redirect('/roles/'.$role_id.'/edit')->with('success', $message);
    }

    /*
     * Only a superuser may open or change the Superuser role (role 1), because it passes every
     * permission check. Anyone else gets a 403.
     */
    private function authorize_change(Role $role): void
    {
        abort_if($role->id == 1 && ! Auth::user()->is_superuser(), 403);
    }
}
