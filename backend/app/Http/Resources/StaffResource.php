<?php

namespace App\Http\Resources;

use App\Models\Staff;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Staff
 */
class StaffResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'name' => $this->fullName(),
            'email' => $this->email,
            'phone' => $this->phone,
            'is_active' => $this->is_active,
            'job_title' => $this->whenLoaded('jobTitle'),
            'has_login' => $this->when(
                $this->relationLoaded('user'),
                fn () => $this->getRelation('user') !== null,
            ),
            'created_at' => $this->created_at,
        ];
    }
}
