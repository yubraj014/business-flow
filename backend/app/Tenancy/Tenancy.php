<?php

namespace App\Tenancy;

use App\Models\Business;
use Illuminate\Support\Facades\DB;

/**
 * Holds the business for the current request (or job) and points
 * the `tenant` connection at that business's database.
 */
class Tenancy
{
    private ?Business $current = null;

    public function initialize(Business $business): void
    {
        $this->current = $business;

        config(['database.connections.tenant.database' => $business->database]);
        DB::purge('tenant'); // drop any old connection so the next query uses the new database
    }

    public function end(): void
    {
        $this->current = null;

        config(['database.connections.tenant.database' => null]);
        DB::purge('tenant');
    }

    public function current(): ?Business
    {
        return $this->current;
    }

    public function initialized(): bool
    {
        return $this->current !== null;
    }
}
