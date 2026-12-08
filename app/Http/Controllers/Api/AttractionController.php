<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreAttractionRequest;
use App\Http\Requests\Api\UpdateAttractionRequest;
use App\Http\Resources\AttractionResource;
use App\Models\Attraction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;

class AttractionController extends Controller
{
    /**
     * Display a listing of attractions.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $authUserId = $request->user('api')?->id;

        $query = Attraction::query()
            ->with(['user', 'province', 'category'])
            ->withCount('favorites')
            ->latest();

        if ($authUserId) {
            $query->withExists([
                'favorites as is_favorited' => fn ($q) => $q->where('user_id', $authUserId),
            ]);
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->integer('user_id'));
        }

        if ($request->filled('province_id')) {
            $query->where('province_id', $request->integer('province_id'));
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->integer('category_id'));
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return AttractionResource::collection($query->paginate($perPage));
    }

    /**
     * Store a newly created attraction (supports multi-image upload via `images[]`).
     */
    public function store(StoreAttractionRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['user_id'] = $request->user()->id;

        $storedImages = [];

        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $image) {
                $storedImages[] = $image->store('attractions', 'public');
            }
        }

        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image')->store('attractions', 'public');
            if (count($storedImages) === 0) {
                $storedImages[] = $data['image'];
            }
        } elseif (count($storedImages) > 0) {
            $data['image'] = $storedImages[0];
        }

        $data['images'] = $storedImages;

        $attraction = Attraction::create($data)
            ->load(['user', 'province', 'category'])
            ->loadCount('favorites');

        $attraction->setAttribute('is_favorited', false);

        return (new AttractionResource($attraction))
            ->additional(['message' => 'Attraction created successfully.'])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Display the specified attraction along with related recommendations.
     */
    public function show(Request $request, Attraction $attraction): AttractionResource
    {
        $authUserId = $request->user('api')?->id;
        $limit = min(max($request->integer('recommendations_limit', 4), 1), 12);

        $recommendationsQuery = Attraction::query()
            ->with(['province', 'category'])
            ->withCount('favorites')
            ->whereKeyNot($attraction->id)
            ->orderByRaw(
                'CASE
                    WHEN province_id = ? AND category_id = ? THEN 3
                    WHEN province_id = ? THEN 2
                    WHEN category_id = ? THEN 1
                    ELSE 0
                END DESC',
                [
                    $attraction->province_id,
                    $attraction->category_id,
                    $attraction->province_id,
                    $attraction->category_id,
                ]
            )
            ->orderByDesc('average_rating')
            ->limit($limit);

        if ($authUserId) {
            $recommendationsQuery->withExists([
                'favorites as is_favorited' => fn ($q) => $q->where('user_id', $authUserId),
            ]);
        }

        $recommendations = $recommendationsQuery->get();

        $attraction->load(['user', 'province', 'category'])->loadCount('favorites');
        $attraction->setAttribute(
            'is_favorited',
            $authUserId ? $attraction->favorites()->where('user_id', $authUserId)->exists() : false
        );

        return (new AttractionResource($attraction))
            ->additional([
                'recommendations' => AttractionResource::collection($recommendations),
            ]);
    }

    /**
     * Update the specified attraction (only creator or Developer/Admin).
     */
    public function update(UpdateAttractionRequest $request, Attraction $attraction): AttractionResource|JsonResponse
    {
        $user = $request->user();

        if (! $user->isDeveloperRole() && ! $user->isAdminRole() && $attraction->user_id !== $user->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $data = $request->validated();

        if ($request->hasFile('images')) {
            $this->deleteStoredImages($attraction->images ?? []);

            $storedImages = [];

            foreach ($request->file('images') as $image) {
                $storedImages[] = $image->store('attractions', 'public');
            }

            $data['images'] = $storedImages;

            if (! $request->hasFile('image')) {
                $data['image'] = $storedImages[0] ?? null;
            }
        }

        if ($request->hasFile('image')) {
            if ($attraction->image && ! str_starts_with($attraction->image, 'http')) {
                Storage::disk('public')->delete($attraction->image);
            }

            $data['image'] = $request->file('image')->store('attractions', 'public');
        }

        $attraction->update($data);

        $fresh = $attraction->fresh(['user', 'province', 'category'])
            ->loadCount('favorites');

        $fresh->setAttribute(
            'is_favorited',
            $fresh->favorites()->where('user_id', $user->id)->exists()
        );

        return (new AttractionResource($fresh))
            ->additional(['message' => 'Attraction updated successfully.']);
    }

    /**
     * Remove the specified attraction (only creator or Developer/Admin).
     */
    public function destroy(Request $request, Attraction $attraction): JsonResponse
    {
        $user = $request->user();

        if (! $user->isDeveloperRole() && ! $user->isAdminRole() && $attraction->user_id !== $user->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $paths = array_unique(array_filter([
            $attraction->image,
            ...($attraction->images ?? []),
        ]));

        $this->deleteStoredImages($paths);
        $attraction->delete();

        return response()->json([
            'message' => 'Attraction deleted successfully.',
        ]);
    }

    /**
     * @param  array<int, string>  $images
     */
    private function deleteStoredImages(array $images): void
    {
        foreach ($images as $path) {
            if (is_string($path) && $path !== '' && ! str_starts_with($path, 'http') && ! str_starts_with($path, 'seeder/') && ! str_starts_with($path, 'images/')) {
                Storage::disk('public')->delete($path);
            }
        }
    }
}
