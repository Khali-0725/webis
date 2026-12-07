<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\AuditLog
 */
class AuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        if ($request->user()->isProvider()) {
            return [
                'id' => $this->id,
                'action' => $this->action,
                'auditable_type' => 'User',
                'auditable_id' => $request->user()->id,
                'created_at' => $this->created_at?->toIso8601String(),
            ];
        }

        return [
            'id' => $this->id,
            'actor' => $this->whenLoaded('actor', fn () => $this->actor ? [
                'id' => $this->actor->id,
                'full_name' => $this->actor->full_name,
            ] : null),
            'action' => $this->action,
            'auditable_type' => $this->auditable_type ? class_basename($this->auditable_type) : null,
            'auditable_id' => $this->auditable_id,
            'metadata' => $this->metadata,
            'ip_address' => $this->ip_address,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
