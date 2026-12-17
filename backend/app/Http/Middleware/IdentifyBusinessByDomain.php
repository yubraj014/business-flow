<?php

namespace App\Http\Middleware;

use App\Models\Business;
use App\Tenancy\Tenancy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * TEN-01..04: the business is chosen ONLY from the request's domain.
 */
class IdentifyBusinessByDomain
{
    public function __construct(private Tenancy $tenancy) {}

    public function handle(Request $request, Closure $next): Response
    {
        $business = Business::query()->where('domain', $request->getHost())->first();

        abort_if($business === null, 404);                                  // TEN-01
        abort_unless($business->isActive(), 403, 'Business unavailable.'); // TEN-02

        $this->tenancy->initialize($business);                             // TEN-03

        return $next($request);
    }
}
