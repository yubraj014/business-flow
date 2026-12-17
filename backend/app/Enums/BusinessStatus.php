<?php

namespace App\Enums;

enum BusinessStatus: string
{
    case Provisioning = 'provisioning';
    case Active = 'active';
    case Suspended = 'suspended';
    case Failed = 'failed';

    /** TEN-02: only active businesses accept requests. */
    public function acceptsRequests(): bool
    {
        return $this === self::Active;
    }
}
