<?php

namespace App\Access;

use App\Models\JobTitle;
use App\Models\Role;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Creates the owner's staff record and Admin login in the current tenant database (TEN-12).
 */
final class CreateFirstAdmin
{
    public function run(string $email): User
    {
        return DB::connection('tenant')->transaction(function () use ($email): User {
            $existing = User::query()->where('email', $email)->first();

            if ($existing !== null) {
                return $existing; // already created by an earlier attempt
            }

            $staff = Staff::create([
                'job_title_id' => JobTitle::query()->where('name', DefaultAccess::OWNER_JOB_TITLE)->value('id'),
                'first_name' => 'Owner', // the owner updates their name after first login
                'last_name' => '',
                'email' => $email,
            ]);

            return User::create([
                'staff_id' => $staff->id,
                'role_id' => Role::query()->where('name', DefaultAccess::ADMIN_ROLE)->firstOrFail()->id,
                'email' => $email,
                // no password: the owner sets it through the invitation (TEN-14)
            ]);
        });
    }
}
