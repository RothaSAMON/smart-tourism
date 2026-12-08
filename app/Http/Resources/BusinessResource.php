<?php

namespace App\Http\Resources;

use App\Models\Business;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Business
 */
class BusinessResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $images = is_array($this->images) ? $this->images : [];

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'province_id' => $this->province_id,
            'owner' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ]),
            'province' => $this->whenLoaded('province', fn () => $this->province ? [
                'id' => $this->province->id,
                'name' => $this->province->name,
            ] : null),
            'category' => $this->category,
            'name' => $this->name,
            'address' => $this->address,
            'latitude' => $this->latitude !== null ? (float) $this->latitude : null,
            'longitude' => $this->longitude !== null ? (float) $this->longitude : null,
            'phone' => $this->phone,
            'website' => $this->website,
            // 'images' => $images,
            'image_urls' => array_map(
                fn (string $path): string => str_starts_with($path, 'http')
                    ? $path
                    : (str_starts_with($path, 'images/')
                        ? asset($path)
                        : Storage::disk('public')->url($path)),
                $images
            ),
            'status' => $this->status,
            'favorites_count' => $this->whenCounted('favorites', fn () => (int) $this->favorites_count, 0),
            'is_favorited' => (bool) ($this->is_favorited ?? false),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
