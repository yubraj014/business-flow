<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, Notifiable;

    protected $connection = 'tenant';

    protected $fillable = ['staff_id', 'role_id', 'email', 'password', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    /** @var list<string>|null worked out once per request, cleared when overrides change */
    private ?array $permissionKeysCache = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * The user's name lives on the staff record.
     *
     * @return BelongsTo<Staff, $this>
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    /**
     * Exactly one role (ACC-05).
     *
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * Per-user grants and revokes (ACC-14, ACC-17).
     *
     * @return BelongsToMany<Permission, $this>
     */
    public function permissionOverrides(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class)
            ->withPivot('type', 'granted_by_user_id', 'reason', 'created_at');
    }

    /**
     * Effective permissions = (role's permissions + grants) - revokes. Revoke always wins (ACC-14, ACC-15).
     *
     * @return list<string>
     */
    public function permissionKeys(): array
    {
        if ($this->permissionKeysCache !== null) {
            return $this->permissionKeysCache;
        }

        $fromRole = Permission::query()
            ->whereHas('roles', fn ($query) => $query->whereKey($this->role_id))
            ->pluck('key');

        // permission key => 'grant' or 'revoke'
        $overrides = DB::connection('tenant')->table('permission_user')
            ->join('permissions', 'permissions.id', '=', 'permission_user.permission_id')
            ->where('permission_user.user_id', $this->id)
            ->pluck('permission_user.type', 'permissions.key');

        $granted = $overrides->filter(fn ($type) => $type === 'grant')->keys();
        $revoked = $overrides->filter(fn ($type) => $type === 'revoke')->keys();

        return $this->permissionKeysCache = $fromRole
            ->merge($granted)
            ->unique()
            ->diff($revoked)
            ->sort()
            ->values()
            ->all();
    }

    public function hasPermission(string $key): bool
    {
        return in_array($key, $this->permissionKeys(), true);
    }

    public function canLogIn(): bool
    {
        $staff = $this->staff()->first(); // soft-deleted staff come back as null

        return $this->is_active && $staff !== null && $staff->is_active;
    }

    public function grantPermission(string $key, ?User $by = null, ?string $reason = null): void
    {
        $this->setPermissionOverride($key, 'grant', $by, $reason);
    }

    public function revokePermission(string $key, ?User $by = null, ?string $reason = null): void
    {
        $this->setPermissionOverride($key, 'revoke', $by, $reason);
    }

    /** Remove a grant or revoke, so the user is back to what their role gives. */
    public function clearPermissionOverride(string $key): void
    {
        $permission = Permission::query()->where('key', $key)->firstOrFail();
        $this->permissionOverrides()->detach($permission->id);
        $this->permissionKeysCache = null;
    }

    private function setPermissionOverride(string $key, string $type, ?User $by, ?string $reason): void
    {
        $permission = Permission::query()->where('key', $key)->firstOrFail();

        // One row per user + permission: a grant replaces a revoke and the other way round (ACC-15).
        // Who and why are always recorded (ACC-17).
        $this->permissionOverrides()->syncWithoutDetaching([
            $permission->id => ['type' => $type, 'granted_by_user_id' => $by?->id, 'reason' => $reason],
        ]);

        $this->permissionKeysCache = null;
    }

    /**
     * @return HasOne<UserInvitation, $this>
     */
    public function invitation(): HasOne
    {
        return $this->hasOne(UserInvitation::class);
    }
}
