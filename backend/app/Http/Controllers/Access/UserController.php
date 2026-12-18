<?php

namespace App\Http\Controllers\Access;

use App\Access\AccessRules;
use App\Access\InviteUser;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Business;
use App\Models\Role;
use App\Models\Staff;
use App\Models\User;
use App\Tenancy\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    private const WITH = ['staff', 'role', 'invitation'];

    public function index(): AnonymousResourceCollection
    {
        return UserResource::collection(User::query()->with(self::WITH)->orderBy('email')->paginate(50));
    }

    /** Give a staff member a login; they set their own password through the invitation (ACC-04..06). */
    public function store(Request $request, Tenancy $tenancy): JsonResponse
    {
        $data = $request->validate([
            'staff_id' => [
                'required', 'integer',
                Rule::exists(Staff::class, 'id')->whereNull('deleted_at'),
                Rule::unique(User::class, 'staff_id'), // ACC-04: one login per staff member
            ],
            'role_id' => ['required', 'integer', Rule::exists(Role::class, 'id')], // ACC-05
            'email' => ['required', 'email', 'max:255', Rule::unique(User::class, 'email')],
        ]);

        $actor = $this->actor($request);
        AccessRules::assertCanAssignRole($actor, Role::query()->findOrFail($data['role_id']));

        $user = User::create($data); // no password until the invitation is accepted
        (new InviteUser)->run($user, $this->business($tenancy), $actor);

        return (new UserResource($user->load(self::WITH)))->response()->setStatusCode(201);
    }

    public function updateRole(Request $request, User $user): UserResource
    {
        $data = $request->validate(['role_id' => ['required', 'integer', Rule::exists(Role::class, 'id')]]);
        $actor = $this->actor($request);
        $role = Role::query()->findOrFail($data['role_id']);

        AccessRules::assertNotSelf($actor, $user, 'role_id');
        AccessRules::assertCanAssignRole($actor, $role);
        AccessRules::assertKeepsAnAdmin($user, newRole: $role);

        $user->update(['role_id' => $role->id]);

        return new UserResource($user->load(self::WITH));
    }

    /** ACC-10: disabling ends access straight away. */
    public function disable(Request $request, User $user): UserResource
    {
        AccessRules::assertNotSelf($this->actor($request), $user, 'user');
        AccessRules::assertKeepsAnAdmin($user, deactivating: true);

        DB::connection('tenant')->transaction(function () use ($user) {
            $user->update(['is_active' => false]);
            $user->tokens()->delete();
        });

        return new UserResource($user->load(self::WITH));
    }

    public function enable(Request $request, User $user): UserResource
    {
        $actor = $this->actor($request);
        AccessRules::assertNotSelf($actor, $user, 'user');
        AccessRules::assertCanAssignRole($actor, $user->role()->firstOrFail()); // can't re-enable someone above you

        $user->update(['is_active' => true]);

        return new UserResource($user->load(self::WITH));
    }

    public function resendInvitation(Request $request, User $user, Tenancy $tenancy): Response
    {
        if ($user->password !== null) {
            throw ValidationException::withMessages(['user' => 'This user has already set a password.']);
        }

        (new InviteUser)->run($user, $this->business($tenancy), $this->actor($request));

        return response()->noContent();
    }

    private function actor(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }

    private function business(Tenancy $tenancy): Business
    {
        $business = $tenancy->current();

        if ($business === null) {
            abort(404);
        }

        return $business;
    }
}
