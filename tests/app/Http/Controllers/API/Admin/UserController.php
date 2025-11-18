<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\API\BaseCrudController;
use App\Http\Resources\UserResource;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class UserController extends BaseCrudController
{
    protected string $model = User::class;
    protected array $with = ['roles'];
    protected ?string $resource = UserResource::class;
    protected array $allowedIncludes = ['roles'];

    protected array $rulesStore = [];
    protected array $rulesUpdate = [];

    protected function applyFilters(Builder $q, Request $r): Builder
    {
        $roles = $r->query('roles');

        if ($roles !== null) {
            $roleSlugs = collect(is_array($roles) ? $roles : [$roles])
                ->flatMap(function ($value) {
                    if (is_array($value)) {
                        return $value;
                    }

                    return explode(',', (string) $value);
                })
                ->map(fn ($role) => trim((string) $role))
                ->filter(fn ($role) => $role !== '')
                ->unique()
                ->values()
                ->all();

            if ($roleSlugs) {
                $q->whereHas('roles', fn (Builder $roleQuery) => $roleQuery->whereIn('slug', $roleSlugs));
            }
        }

        if (($search = trim((string) $r->query('search', ''))) !== '') {
            $like = "%{$search}%";

            $q->where(function (Builder $builder) use ($like) {
                $builder
                    ->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhereRaw("concat_ws(' ', first_name, last_name) like ?", [$like]);

                if ($this->userTableHasColumn('username')) {
                    $builder->orWhere('username', 'like', $like);
                }

                if ($this->userTableHasColumn('phone')) {
                    $builder->orWhere('phone', 'like', $like);
                }
            });
        }

        return parent::applyFilters($q, $r);
    }

    protected function userTableHasColumn(string $column): bool
    {
        static $cache = [];

        if (!array_key_exists($column, $cache)) {
            $cache[$column] = Schema::hasColumn('users', $column);
        }

        return $cache[$column];
    }

    protected function ensureCanManageSupers(Request $request): void
    {
        $actor = $request->user();

        abort_if(
            !$actor || (!$actor->super_user && !$actor->manage_supers),
            403,
            'Forbidden'
        );
    }

    public function __construct()
    {
        $this->rulesStore = [
            'first_name' => ['nullable', 'string', 'max:120'],
            'last_name'  => ['nullable', 'string', 'max:120'],
            'email'      => ['nullable', 'email', 'max:120', Rule::unique('users', 'email')],
            'username'   => ['nullable', 'string', 'max:60', Rule::unique('users', 'username')],
            'password'   => ['nullable', 'string', 'min:8'],
            'roles'      => ['array'],
        ];

        $this->rulesUpdate = [
            'first_name' => ['nullable', 'string', 'max:120'],
            'last_name'  => ['nullable', 'string', 'max:120'],
            'email'      => ['nullable', 'email', 'max:120'],
            'username'   => ['nullable', 'string', 'max:60'],
            'password'   => ['nullable', 'string', 'min:8'],
            'roles'      => ['array'],
        ];
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rulesStore);

        $user = new User();
        $user->fill(collect($data)->except(['password', 'roles'])->all());

        if (!empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }

        $user->save();

        if (!empty($data['roles'])) {
            foreach ($data['roles'] as $slug) {
                $user->assignRole($slug);
            }
        }

        $user->refresh();

        $this->cacheFlush();

        return $this->resource
            ? $this->resource::make($user)->response()->setStatusCode(201)
            : response()->json($user, 201);
    }

    public function update(Request $request, int $id)
    {
        $user = User::findOrFail($id);

        $rules = $this->rulesUpdate;
        $rules['email'][] = Rule::unique('users', 'email')->ignore($user->id);
        $rules['username'][] = Rule::unique('users', 'username')->ignore($user->id);

        $data = $request->validate($rules);

        $user->fill(collect($data)->except(['password', 'roles'])->all());

        if (!empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }

        $user->save();

        if (array_key_exists('roles', $data)) {
            $ids = Role::whereIn('slug', $data['roles'] ?? [])->pluck('id')->all();
            $user->roles()->sync($ids);
        }

        $user->refresh();

        $this->cacheFlush();

        return $this->resource
            ? $this->resource::make($user)
            : response()->json($user);
    }

    public function destroy(int $id)
    {
        $user = User::findOrFail($id);
        $user->tokens()->delete();
        $user->delete();

        $this->cacheFlush();

        return response()->json(['message' => 'OK']);
    }

    public function makeSuper(Request $request, int $id)
    {
        $this->ensureCanManageSupers($request);

        $user = User::findOrFail($id);

        if (!$user->super_user) {
            $user->forceFill(['super_user' => true])->save();
            $this->cacheFlush();
        }

        $user->refresh();

        return $this->resource
            ? $this->resource::make($user)
            : response()->json($user);
    }

    public function removeSuper(Request $request, int $id)
    {
        $this->ensureCanManageSupers($request);

        $user = User::findOrFail($id);

        if ($user->super_user) {
            $user->forceFill(['super_user' => false])->save();
            $this->cacheFlush();
        }

        $user->refresh();

        return $this->resource
            ? $this->resource::make($user)
            : response()->json($user);
    }
}
