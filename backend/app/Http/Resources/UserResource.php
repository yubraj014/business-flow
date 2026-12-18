<?php

namespace App\Http\Resources;

use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'staff_id' => $this->staff_id,
            'email' => $this->email,
            'name' => $this->whenLoaded('staff', fn () => $this->staff->fullName()),
            'role' => $this->whenLoaded('role', fn () => ['id' => $this->role->id, 'name' => $this->role->name]),
            'is_active' => $this->is_active,
            'last_login_at' => $this->last_login_at,
            'invitation_pending' => $this->password === null,
            'invitation_expires_at' => $this->whenLoaded('invitation', function () {
                /** @var UserInvitation|null $invitation */
                $invitation = $this->invitation;

                return $invitation?->expires_at;
            }),
        ];
    }
}
