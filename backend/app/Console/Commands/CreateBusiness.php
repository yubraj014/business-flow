<?php

namespace App\Console\Commands;

use App\Models\Business;
use App\Tenancy\ProvisionBusiness;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateBusiness extends Command
{
    protected $signature = 'business:create {name} {acronym} {domain} {owner_email}';

    protected $description = 'Register a business and provision its database (super admin task)';

    public function handle(ProvisionBusiness $provision): int
    {
        $data = $this->arguments();

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:150'],
            'acronym' => ['required', 'regex:/^[a-z0-9]+$/', 'max:30', 'unique:central.businesses,acronym'],
            'domain' => ['required', 'string', 'max:255', 'unique:central.businesses,domain'],
            'owner_email' => ['required', 'email'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $business = Business::create($validator->validated());
        $provision->handle($business);

        $this->info("Business {$business->name} is active, database {$business->database}.");

        return self::SUCCESS;
    }
}
