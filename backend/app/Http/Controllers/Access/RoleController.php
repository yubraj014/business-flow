<?php

namespace App\Http\Controllers\Access;

use App\Access\AccessRules;
use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RoleController extends Controller
{
    /** ACC-11: the fixed list, read-only (there is no endpoint to create permissions). */
    public function permissions(): JsonResponse
    {
        return response()->json([
            'data' => Permission::query()->orderBy('module')->orderBy('key')->get(['id', 'key', 'module', 'description']),
        ]);
    }

    public function index(): JsonResponse
    {
        $roles = Role::query()->with('permissions')->withCount('users')->orderBy('name')->get();

        return response()->json(['data' => $roles->map(fn (Role $role) => $this->present($role))]);
    }

    /**  custom roles from the existing permissions. */
    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null, permissionsRequired: true);
        AccessRules::assertHoldsAll($this->actor($request), $data['permissions'], 'permissions'); // ACC-18

        $role = DB::connection('tenant')->transaction(function () use ($data): Role {
            $role = Role::create(['name' => $data['name'], 'description' => $data['description'] ?? null]);
            $role->permissions()->sync($this->permissionIds($data['permissions']));

            return $role;
        });

        return response()->json(['data' => $this->present($role->load('permissions')->loadCount('users'))], 201);
    }

    public function update(Request $request, Role $role): JsonResponse
    {
        $data = $this->validated($request, $role, permissionsRequired: false);
        $actor = $this->actor($request);

        if (array_key_exists('permissions', $data)) {
            if ($role->is_system) {
                throw ValidationException::withMessages(['permissions' => 'The Admin role always has every permission.']); // ACC-12
            }

            if ($actor->role_id === $role->id) {
                throw ValidationException::withMessages(['permissions' => 'You cannot change the permissions of your own role.']); // ACC-18
            }

            $current = $role->permissions()->pluck('key')->all();
            $changed = array_merge(array_diff($current, $data['permissions']), array_diff($data['permissions'], $current));
            AccessRules::assertHoldsAll($actor, $changed, 'permissions'); // ACC-18
        }

        DB::connection('tenant')->transaction(function () use ($role, $data) {
            $role->update(['name' => $data['name'], 'description' => $data['description'] ?? null]); // renaming is safe (ACC-16)

            if (array_key_exists('permissions', $data)) {
                $role->permissions()->sync($this->permissionIds($data['permissions']));
            }
        });

        return response()->json(['data' => $this->present($role->load('permissions')->loadCount('users'))]);
    }

    public function destroy(Role $role): Response
    {
        if ($role->is_system) {
            throw ValidationException::withMessages(['role' => 'The Admin role cannot be deleted.']); // ACC-12
        }

        if ($role->users()->exists()) {
            throw ValidationException::withMessages(['role' => 'This role is still given to users.']); // ACC-13
        }

        $role->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Role $role, bool $permissionsRequired): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique(Role::class, 'name')->ignore($role)],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => [$permissionsRequired ? 'present' : 'sometimes', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::exists(Permission::class, 'key')],
        ]);
    }

    /**
     * @param  array<int, string>  $keys
     * @return array<int, int>
     */
    private function permissionIds(array $keys): array
    {
        return Permission::query()->whereIn('key', $keys)->pluck('id')->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Role $role): array
    {
        return [
            'id' => $role->id,
            'name' => $role->name,
            'description' => $role->description,
            'is_system' => $role->is_system,
            'users_count' => $role->getAttribute('users_count'),
            'permissions' => $role->permissions->pluck('key')->sort()->values()->all(),
        ];
    }

    private function actor(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }
}
