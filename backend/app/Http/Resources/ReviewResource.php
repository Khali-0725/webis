<?php

namespace App\Http\Resources;

use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Defines the review fields included in JSON responses from the API.
 *
 * @mixin Review
 */
class ReviewResource extends JsonResource
{
    /**
     * Converts the review model into an API response array. Fields and loaded relationships are
     * selected explicitly here.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'booking_id' => $this->booking_id,
            'booking_reference' => $this->whenLoaded('booking', fn () => $this->booking?->booking_code),
            'scheduled_date' => $this->whenLoaded('booking', fn () => $this->booking?->scheduled_date?->toDateString()),
            'rating' => $this->rating,
            'comment' => $this->comment,
            'is_visible' => $this->is_visible,
            'provider_reply' => $this->provider_reply,
            'replied_at' => $this->replied_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
            'client' => $this->whenLoaded('client', fn () => [
                'id' => $this->client->id,
                'full_name' => $this->client->full_name,
            ]),
            'service_title' => $this->whenLoaded('booking', fn () => $this->booking->service?->title),
        ];
    }
}
