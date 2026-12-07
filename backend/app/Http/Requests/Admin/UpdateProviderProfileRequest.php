<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Provider\UpdateProviderProfileRequest as ProviderUpdateProfileRequest;

/**
 * Same field rules as the provider's own profile form - only the gate differs.
 */
class UpdateProviderProfileRequest extends ProviderUpdateProfileRequest
{
    /**
     * Decides whether Laravel should accept validation for this caller before the controller runs.
     */
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }
}
