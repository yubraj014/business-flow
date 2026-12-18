<?php

namespace App\Console\Commands;

use App\Access\InviteUser;
use App\Models\Business;
use App\Models\User;
use App\Tenancy\Tenancy;
use Illuminate\Console\Command;

class InviteBusinessOwner extends Command
{
    protected $signature = 'business:invite-owner {acronym}';

    protected $description = "Send (or resend) the owner's invitation to set their password";

    public function handle(Tenancy $tenancy): int
    {
        $business = Business::query()->where('acronym', $this->argument('acronym'))->first();

        if ($business === null || ! $business->isActive()) {
            $this->error('No active business with that acronym.');

            return self::FAILURE;
        }

        $tenancy->initialize($business);

        try {
            $owner = User::query()->where('email', $business->owner_email)->first();

            if ($owner === null) {
                $this->error('The owner has no user account in this business.');

                return self::FAILURE;
            }

            if ($owner->password !== null) {
                $this->warn('The owner has already set a password.');

                return self::FAILURE;
            }

            (new InviteUser)->run($owner, $business);
            $this->info("Invitation queued for {$owner->email}.");

            return self::SUCCESS;
        } finally {
            $tenancy->end();
        }
    }
}
