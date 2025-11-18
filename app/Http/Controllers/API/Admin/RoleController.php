<?php

namespace App\Http\Controllers\API\Admin;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\Permission;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    public function index()
    {
        return Role::with('permissions:id,name,group')->paginate(50);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'slug'        => ['required','string','max:120', 'alpha_dash', Rule::unique('roles','slug')],
            'name'        => ['required','string','max:120'],
            'description' => ['nullable','string','max:400'],
            'is_default'  => ['integer'],
            'permissions' => ['array'], // listă de nume permisiuni (sau IDs)
        ]);

        $role = Role::create(collect($data)->except('permissions')->all());

        if (!empty($data['permissions'])) {
            $permIds = Permission::whereIn('name', $data['permissions'])->pluck('id')->all();
            $role->permissions()->sync($permIds);
        }

        return $role->load('permissions:id,name,group');
    }

    public function update(Request $request, Role $role)
    {
        $data = $request->validate([
            'slug'        => ['sometimes','string','max:120','alpha_dash', Rule::unique('roles','slug')->ignore($role->id)],
            'name'        => ['sometimes','string','max:120'],
            'description' => ['nullable','string','max:400'],
            'is_default'  => ['integer'],
            'permissions' => ['array'],
        ]);

        $role->update(collect($data)->except('permissions')->all());

        if (array_key_exists('permissions', $data)) {
            $permIds = Permission::whereIn('name', $data['permissions'] ?? [])->pluck('id')->all();
            $role->permissions()->sync($permIds);
        }

        return $role->load('permissions:id,name,group');
    }

    public function destroy(Role $role)
    {
        $role->permissions()->detach();
        $role->users()->detach();
        $role->delete();
        return response()->json(['message' => 'OK']);
    }
}
