<?php

namespace Tests\Fixtures;

use App\Models\CompanyProfile;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RenameCompanyJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $tradingName) {}

    public function handle(): void
    {
        CompanyProfile::query()->sole()->update(['trading_name' => $this->tradingName]);
    }
}
