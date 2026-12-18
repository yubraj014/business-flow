<?php

namespace App\Access;

use App\Models\Business;
use App\Models\User;
use App\Models\UserInvitation;
use App\Notifications\UserInvited;
use Illuminate\Support\Str;

/**
 * Creates (or replaces) a user's invitation and emails a link to the business's own domain (ACC-06, TEN-14).
 */
final class InviteUser
{
    public function run(User $user, Business $business, ?User $by = null): void
    {
        $plainToken = Str::random(64);

        UserInvitation::updateOrCreate(
            ['user_id' => $user->id],
            [
                'token' => hash('sha256', $plainToken),
                'expires_at' => now()->addHours((int) config('access.invitation_hours')),
                'invited_by_user_id' => $by?->id,
            ],
        );

        $url = str_replace('{domain}', $business->domain, (string) config('access.frontend_url'))
            .'/accept-invitation?token='.$plainToken;

        $user->notify(new UserInvited($business->name, $url));
    }
}
