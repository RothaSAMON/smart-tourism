<?php

namespace App\Http\Resources;

use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Event
 */
class EventResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'province_id' => $this->province_id,
            'province' => $this->whenLoaded('province', fn () => $this->province ? [
                'id' => $this->province->id,
                'name' => $this->province->name,
                'image_url' => $this->province->image
                    ? (str_starts_with($this->province->image, 'http')
                        ? $this->province->image
                        : (str_starts_with($this->province->image, 'images/')
                            ? asset($this->province->image)
                            : Storage::disk('public')->url($this->province->image)))
                    : null,
            ] : null),
            'title' => $this->title,
            'description' => $this->description,
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'location' => $this->location,
            'image' => $this->image,
            'image_url' => $this->image
                ? (str_starts_with($this->image, 'http')
                    ? $this->image
                    : (str_starts_with($this->image, 'images/')
                        ? asset($this->image)
                        : Storage::disk('public')->url($this->image)))
                : null,
            'favorites_count' => $this->whenCounted('favorites', fn () => (int) $this->favorites_count, 0),
            'is_favorited' => (bool) ($this->is_favorited ?? false),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
