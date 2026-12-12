<?php

namespace App\Http\Resources;

use App\Models\Province;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Province
 */
class ProvinceResource extends JsonResource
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
            'name' => $this->name,
            'khmer_name' => $this->khmer_name,
            'capital' => $this->capital,
            'description' => $this->description,
            'status' => $this->status,
            // 'image' => $this->image,
            'image_url' => $this->image
                ? (str_starts_with($this->image, 'http')
                    ? $this->image
                    : (str_starts_with($this->image, 'images/')
                        ? asset($this->image)
                        : Storage::disk('public')->url($this->image)))
                : null,
            'attractions_count' => $this->whenCounted('attractions'),
            'events_count' => $this->whenCounted('events'),
            'businesses_count' => $this->whenCounted('businesses'),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
