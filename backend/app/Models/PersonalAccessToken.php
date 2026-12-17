<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

/**
 * Sanctum tokens live in each business's own database (TEN-07).
 */
class PersonalAccessToken extends SanctumPersonalAccessToken
{
    protected $connection = 'tenant';
}
