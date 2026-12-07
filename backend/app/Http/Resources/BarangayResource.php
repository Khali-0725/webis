<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Defines the barangay fields included in JSON responses from the API.
 */
class BarangayResource extends JsonResource
{
    /**
     * Converts the barangay model into an API response array. Fields and loaded relationships are
     * selected explicitly here.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'municipality' => $this->municipality,
            'province' => $this->province,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'is_active' => $this->is_active,
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }
}
