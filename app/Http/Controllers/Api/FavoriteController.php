<?php

namespace App\Http\Controllers\Api;

use App\Enums\FavoriteTypeEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ToggleFavoriteRequest;
use App\Http\Resources\FavoriteResource;
use App\Models\Attraction;
use App\Models\Business;
use App\Models\Event;
use App\Models\Favorite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class FavoriteController extends Controller
{
    /**
     * Display the authenticated user's saved favorites.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'type' => ['nullable', 'string', Rule::enum(FavoriteTypeEnum::class)],
        ]);

        $query = Favorite::query()
            ->where('user_id', $request->user()->id)
            ->whereHasMorph(
                'favoritable',
                [Attraction::class, Business::class, Event::class],
                function (Builder $morphQuery, string $type): void {
                    if ($type === Business::class) {
                        $morphQuery->where('status', 'active');
                    }
                }
            )
            ->with([
                'favoritable' => function (MorphTo $morphTo): void {
                    $morphTo->morphWith([
                        Attraction::class => ['user', 'province', 'category'],
                        Business::class => ['user', 'province'],
                        Event::class => ['province'],
                    ])->morphWithCount([
                        Attraction::class => ['favorites'],
                        Business::class => ['favorites'],
                        Event::class => ['favorites'],
                    ]);
                },
            ])
            ->latest();

        if ($request->filled('type')) {
            $type = FavoriteTypeEnum::from($request->string('type')->toString());
            $query->where('favoritable_type', $type->modelClass());
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return FavoriteResource::collection($query->paginate($perPage));
    }

    /**
     * Toggle saving or removing an item from the authenticated user's favorites.
     */
    public function toggle(ToggleFavoriteRequest $request): JsonResponse
    {
        $type = FavoriteTypeEnum::from($request->validated('type'));
        $modelClass = $type->modelClass();
        $favoritableId = (int) $request->validated('id');
        $userId = $request->user()->id;

        $existing = Favorite::query()
            ->where('user_id', $userId)
            ->where('favoritable_type', $modelClass)
            ->where('favoritable_id', $favoritableId)
            ->first();

        if ($existing) {
            $existing->delete();
            $isFavorited = false;
        } else {
            Favorite::create([
                'user_id' => $userId,
                'favoritable_type' => $modelClass,
                'favoritable_id' => $favoritableId,
            ]);
            $isFavorited = true;
        }

        $favoritesCount = Favorite::query()
            ->where('favoritable_type', $modelClass)
            ->where('favoritable_id', $favoritableId)
            ->count();

        return response()->json([
            'message' => $isFavorited ? 'Saved to favorites.' : 'Removed from favorites.',
            'is_favorited' => $isFavorited,
            'favorites_count' => $favoritesCount,
            'type' => $type->value,
            'id' => $favoritableId,
        ]);
    }

    /**
     * Remove a specific favorite belonging to the authenticated user.
     */
    public function destroy(Request $request, Favorite $favorite): JsonResponse
    {
        if ($favorite->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $favorite->delete();

        return response()->json([
            'message' => 'Removed from favorites.',
        ]);
    }
}
