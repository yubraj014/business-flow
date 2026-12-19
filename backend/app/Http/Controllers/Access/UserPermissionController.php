<?php

namespace App\Http\Controllers\Access;

use App\Access\AccessRules;
use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserPermissionController extends Controller
{
    public function index(User $user): JsonResponse
    {
        return $this->summary($user);
    }

    /** Grant or revoke one permission for one user (ACC-14, ACC-15, ACC-17). */
    public function update(Request $request, User $user, Permission $permission): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['grant', 'revoke'])],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $actor = $this->actor($request);
        $this->guard($actor, $user, $permission);

        if ($data['type'] === 'grant') {
            $user->grantPermission($permission->key, $actor, $data['reason'] ?? null);
        } else {
            $user->revokePermission($permission->key, $actor, $data['reason'] ?? null);
        }

        return $this->summary($user);
    }

    /** Remove the grant or revoke, back to what the role gives. */
    public function destroy(Request $request, User $user, Permission $permission): JsonResponse
    {
        $this->guard($this->actor($request), $user, $permission);
        $user->clearPermissionOverride($permission->key);

        return $this->summary($user);
    }

    private function guard(User $actor, User $target, Permission $permission): void
    {
        AccessRules::assertNotSelf($actor, $target, 'user'); // ACC-18

        if ((bool) $target->role()->value('is_system')) {
            throw ValidationException::withMessages(['user' => 'Admins always have every permission.']); // ACC-12
        }

        AccessRules::assertHoldsAll($actor, [$permission->key], 'permission'); // ACC-18
    }

    private function summary(User $user): JsonResponse
    {
        $overrides = DB::connection('tenant')->table('permission_user')
            ->join('permissions', 'permissions.id', '=', 'permission_user.permission_id')
            ->where('permission_user.user_id', $user->id)
            ->orderBy('permissions.key')
            ->get(['permissions.key', 'permission_user.type', 'permission_user.reason', 'permission_user.granted_by_user_id', 'permission_user.created_at']);

        return response()->json(['data' => [
            'effective' => $user->permissionKeys(),
            'overrides' => $overrides,
        ]]);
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
