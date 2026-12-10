<?php

namespace App\Http\Resources;

use App\Models\Testimonial;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Testimonial
 */
class TestimonialResource extends JsonResource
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
            'address' => $this->address,
            'photo' => $this->photo,
            'photo_url' => $this->photo
                ? (str_starts_with($this->photo, 'http')
                    ? $this->photo
                    : (str_starts_with($this->photo, 'images/')
                        ? asset($this->photo)
                        : Storage::disk('public')->url($this->photo)))
                : null,
            'description' => $this->description,
            'rating' => (int) $this->rating,
            'status' => $this->status,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
