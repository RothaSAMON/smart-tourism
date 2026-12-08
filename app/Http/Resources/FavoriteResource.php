<?php

namespace App\Http\Resources;

use App\Enums\FavoriteTypeEnum;
use App\Models\Attraction;
use App\Models\Business;
use App\Models\Event;
use App\Models\Favorite;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Favorite
 */
class FavoriteResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $type = FavoriteTypeEnum::fromModelClass($this->favoritable_type)?->value;

        return [
            'id' => $this->id,
            'type' => $type,
            'favoritable_id' => $this->favoritable_id,
            'item' => $this->whenLoaded('favoritable', function () {
                $favoritable = $this->favoritable;

                if ($favoritable === null) {
                    return null;
                }

                $favoritable->setAttribute('is_favorited', true);

                return match (true) {
                    $favoritable instanceof Attraction => new AttractionResource($favoritable),
                    $favoritable instanceof Business => new BusinessResource($favoritable),
                    $favoritable instanceof Event => new EventResource($favoritable),
                    default => null,
                };
            }),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
