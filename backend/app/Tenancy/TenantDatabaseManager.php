<?php

namespace App\Tenancy;

use App\Models\Business;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class TenantDatabaseManager
{
    public function exists(string $name): bool
    {
        return $this->admin()->selectOne('SELECT 1 AS found FROM pg_database WHERE datname = ?', [$name]) !== null;
    }

    public function create(string $name): void
    {
        $this->assertSafe($name);
        $this->admin()->statement("CREATE DATABASE \"{$name}\"");
    }

    public function drop(string $name): void
    {
        $this->assertSafe($name);
        DB::purge('tenant');
        $this->admin()->statement("DROP DATABASE IF EXISTS \"{$name}\" WITH (FORCE)");
    }

    /** TEN-11: bf_{acronym}, or bf_{acronym}_2, _3 ... if taken. */
    public function generateName(string $acronym): string
    {
        $base = "bf_{$acronym}";
        $name = $base;

        for ($i = 2; $this->isTaken($name); $i++) {
            $name = "{$base}_{$i}";
        }

        return $name;
    }

    private function isTaken(string $name): bool
    {
        return $this->exists($name)
            || Business::withTrashed()->where('database', $name)->exists();
    }

    /** Database names can't be bound as parameters, so only allow a strict pattern. */
    private function assertSafe(string $name): void
    {
        if (! preg_match('/^bf_[a-z0-9_]{1,60}$/', $name)) {
            throw new InvalidArgumentException("Unsafe tenant database name [{$name}].");
        }
    }

    private function admin(): Connection
    {
        return DB::connection('admin');
    }
}
