<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Defines the service category fields included in JSON responses from the API.
 */
class ServiceCategoryResource extends JsonResource
{
    /**
     * Converts the service category model into an API response array. Fields and loaded
     * relationships are selected explicitly here.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'icon' => $this->icon,
            'min_price' => $this->min_price,
            'max_price' => $this->max_price,
            'is_active' => $this->is_active,
            'sort_order' => $this->sort_order,
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }
}
