<?php

namespace App\Http\Resources;

use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Post
 */
class PostResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $images = is_array($this->images) ? $this->images : [];
        $hashtags = is_array($this->hashtags) ? $this->hashtags : [];

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'author' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'profile_path' => $this->user->userAddon?->profile_path,
                'profile_url' => $this->user->userAddon?->profileUrl(),
            ]),
            'province_id' => $this->province_id,
            'province' => $this->whenLoaded('province', fn () => $this->province ? [
                'id' => $this->province->id,
                'name' => $this->province->name,
            ] : null),
            'attraction_id' => $this->attraction_id,
            'attraction' => $this->whenLoaded('attraction', fn () => $this->attraction ? [
                'id' => $this->attraction->id,
                'name' => $this->attraction->name,
            ] : null),
            'caption' => $this->caption,
            'hashtags' => $hashtags,
            'images' => $images,
            'image_urls' => array_map(
                fn (string $path): string => str_starts_with($path, 'http')
                    ? $path
                    : (str_starts_with($path, 'images/')
                        ? asset($path)
                        : Storage::disk('public')->url($path)),
                $images
            ),
            'likes_count' => $this->whenCounted('likes', fn () => (int) $this->likes_count, 0),
            'comments_count' => $this->whenCounted('comments', fn () => (int) $this->comments_count, 0),
            'is_liked' => (bool) ($this->is_liked ?? false),
            'comments' => PostCommentResource::collection($this->whenLoaded('comments')),
            'status' => $this->status,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
