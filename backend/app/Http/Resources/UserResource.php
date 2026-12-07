<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The authenticated user's own record.
 *
 * Never used for *other* users - a public profile has its own resource so
 * email, phone and status can never leak through a relation load.
 *
 * @mixin \App\Models\User
 */
class UserResource extends JsonResource
{
    /**
     * Converts the user model into an API response array. Fields and loaded relationships are selected explicitly here.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'initials' => $this->initials,
            'email' => $this->email,
            'phone' => $this->phone,
            // A just-created User passed to actingAs() may not have nullable
            // database defaults loaded yet. Read the loaded attribute safely.
            'address_line' => $this->resource->getAttributes()['address_line'] ?? null,
            // Relative, not url() - see the comment on qr_image_url in
            // ProviderPaymentMethodResource for why.
            'avatar_url' => $this->avatar_path ? '/api/files/avatar/'.$this->id.'?t='.$this->updated_at->timestamp : null,
            'role' => $this->role->value,
            'role_label' => $this->role->label(),
            'status' => $this->status->value,
            'email_verified' => $this->email_verified_at !== null,
            'password_setup_required' => (bool) ($this->resource->getAttributes()['password_setup_required'] ?? false),
            'home_path' => $this->role->homePath(),
            'provider_verification_status' => $this->isProvider() ? $this->providerProfile?->verification_status?->value : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
