<?php

namespace App\Http\Resources;

use App\Models\Attraction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Attraction
 */
class AttractionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $images = is_array($this->images) ? $this->images : [];

        if (count($images) === 0 && $this->image) {
            $images = [$this->image];
        }

        $coverImage = $this->image ?? ($images[0] ?? null);

        $toUrl = fn (string $path): string => str_starts_with($path, 'http')
            ? $path
            : (str_starts_with($path, 'images/')
                ? asset($path)
                : Storage::disk('public')->url($path));

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'province_id' => $this->province_id,
            'category_id' => $this->category_id,
            'creator' => $this->whenLoaded('user', fn () => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ] : null),
            'province' => $this->whenLoaded('province', fn () => [
                'id' => $this->province->id,
                'name' => $this->province->name,
            ]),
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category->id,
                'name' => $this->category->name,
            ]),
            'name' => $this->name,
            'description' => $this->description,
            'latitude' => $this->latitude !== null ? (float) $this->latitude : null,
            'longitude' => $this->longitude !== null ? (float) $this->longitude : null,
            'address' => $this->address,
            'opening_hour' => $this->opening_hour,
            'closing_hour' => $this->closing_hour,
            'entrance_fee' => (float) $this->entrance_fee,
            'average_rating' => (float) $this->average_rating,
            // 'image' => $coverImage,
            'image_url' => $coverImage ? $toUrl($coverImage) : null,
            // 'images' => $images,
            'image_urls' => array_map($toUrl, $images),
            'favorites_count' => $this->whenCounted('favorites', fn () => (int) $this->favorites_count, 0),
            'is_favorited' => (bool) ($this->is_favorited ?? false),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
