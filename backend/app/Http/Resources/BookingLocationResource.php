<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Defines the booking location fields included in JSON responses from the API.
 */
class BookingLocationResource extends JsonResource
{
    /**
     * Converts the booking location model into an API response array. Fields and loaded
     * relationships are selected explicitly here.
     */
    public function toArray(Request $request): array
    {
        return [
            'address_line' => $this->address_line,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'landmark_notes' => $this->landmark_notes,
            'barangay' => new BarangayResource($this->whenLoaded('barangay')),
        ];
    }
}
