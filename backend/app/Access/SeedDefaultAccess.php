<?php

namespace App\Access;

use App\Models\JobTitle;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

/**
 * Seeds permissions, default roles and job titles into the current tenant database.
 * Safe to run again: nothing is duplicated, and roles an admin has edited are left alone.
 */
final class SeedDefaultAccess
{
    public function run(): void
    {
        DB::connection('tenant')->transaction(function () {
            foreach (DefaultAccess::PERMISSIONS as $key => [$module, $description]) {
                Permission::updateOrCreate(['key' => $key], ['module' => $module, 'description' => $description]);
            }

            $permissionIds = Permission::query()->pluck('id', 'key');

            foreach (DefaultAccess::ROLES as $name => [$description, $keys]) {
                $role = Role::firstOrCreate(['name' => $name], [
                    'description' => $description,
                    'is_system' => $name === DefaultAccess::ADMIN_ROLE,
                ]);

                // A new role gets its defaults. Admin always gets every permission.
                // Other existing roles are not touched, so an admin's changes survive a re-run.
                if ($role->wasRecentlyCreated || $name === DefaultAccess::ADMIN_ROLE) {
                    $ids = $keys === ['*'] ? $permissionIds : $permissionIds->only($keys);
                    $role->permissions()->sync($ids->values()->all());
                }
            }

            foreach (DefaultAccess::JOB_TITLES as $name => $isDriver) {
                JobTitle::firstOrCreate(['name' => $name], ['is_driver' => $isDriver]);
            }
        });
    }
}
