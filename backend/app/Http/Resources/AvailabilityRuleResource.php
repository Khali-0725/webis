<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Defines the availability rule fields included in JSON responses from the API.
 */
class AvailabilityRuleResource extends JsonResource
{
    /**
     * Converts the availability rule model into an API response array. Fields and loaded
     * relationships are selected explicitly here.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'day_of_week' => $this->day_of_week,
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'slot_minutes' => $this->slot_minutes,
            'is_active' => $this->is_active,
        ];
    }
}
