<?php

namespace App\Access;

use App\Models\Role;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * ACC-18: nobody can raise their own access, and a business always keeps an active Admin.
 */
final class AccessRules
{
    public static function assertNotSelf(User $actor, User $target, string $field): void
    {
        if ($actor->is($target)) {
            throw ValidationException::withMessages([$field => 'You cannot change your own access.']);
        }
    }

    /** You can only give a role whose permissions you have yourself. */
    public static function assertCanAssignRole(User $actor, Role $role): void
    {
        $missing = $role->permissions()->whereNotIn('key', $actor->permissionKeys())->pluck('key');

        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages([
                'role_id' => 'You cannot give a role with permissions you do not have: '.$missing->implode(', '),
            ]);
        }
    }

    /** The protected Admin role (is_system) must always have at least one active user. */
    public static function assertKeepsAnAdmin(User $target, ?Role $newRole = null, bool $deactivating = false): void
    {
        $isActiveAdmin = $target->is_active && (bool) $target->role()->value('is_system');
        $staysAdmin = ! $deactivating && ($newRole === null || $newRole->is_system);

        if (! $isActiveAdmin || $staysAdmin) {
            return;
        }

        $otherActiveAdmins = User::query()
            ->where('is_active', true)
            ->whereKeyNot($target->id)
            ->whereHas('role', fn ($query) => $query->where('is_system', true))
            ->count();

        if ($otherActiveAdmins === 0) {
            throw ValidationException::withMessages(['user' => 'The business must keep at least one active Admin.']);
        }
    }
}
