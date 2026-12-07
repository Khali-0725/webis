<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Full self-view of a provider's own profile - includes fields (lat/lng,
 * rejection reason) that must never appear in the public resource.
 */
class ProviderProfileResource extends JsonResource
{
    /**
     * Converts the provider profile model into an API response array. Fields and loaded
     * relationships are selected explicitly here.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'business_name' => $this->business_name,
            'bio' => $this->bio,
            'experience_years' => $this->experience_years,
            'service_category_id' => $this->service_category_id,
            'service_category' => $this->whenLoaded('serviceCategory', fn () => $this->serviceCategory ? [
                'id' => $this->serviceCategory->id,
                'name' => $this->serviceCategory->name,
            ] : null),
            'birthdate' => $this->birthdate?->toDateString(),
            'show_age_publicly' => $this->show_age_publicly,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'verification_status' => $this->verification_status->value,
            'verification_status_label' => $this->verification_status->label(),
            'verified_at' => $this->verified_at?->toIso8601String(),
            'rejection_reason' => $this->rejection_reason,
            'rating_avg' => $this->rating_avg,
            'rating_count' => $this->rating_count,
            'completed_bookings_count' => $this->completed_bookings_count,
            'performance_rate' => $this->performance_rate,
            'violation_count' => $this->violation_count,
            'is_accepting_bookings' => $this->is_accepting_bookings,
            'welcome_message' => $this->welcome_message,
            'exclude_all_holidays' => $this->exclude_all_holidays,
            'base_barangay' => new BarangayResource($this->whenLoaded('baseBarangay')),
            'skills' => $this->whenLoaded('skills', fn () => $this->skills->pluck('skill')),
            'service_areas' => $this->whenLoaded('serviceAreas', fn () => $this->serviceAreas->pluck('barangay_id')),
        ];
    }
}
