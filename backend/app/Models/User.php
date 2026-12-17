<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $connection = 'tenant';

    protected $fillable = ['staff_id', 'role_id', 'email', 'password', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /** The user's name lives on the staff record. @return BelongsTo<Staff, $this> */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    /** Exactly one role (ACC-05). @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** Per-user grants and revokes (ACC-14, ACC-17). @return BelongsToMany<Permission, $this> */
    public function permissionOverrides(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class)
            ->withPivot('type', 'granted_by_user_id', 'reason', 'created_at');
    }
}
