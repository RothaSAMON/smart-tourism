<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreBusinessRequest;
use App\Http\Requests\Api\UpdateBusinessRequest;
use App\Http\Resources\BusinessResource;
use App\Models\Business;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;

class BusinessController extends Controller
{
    /**
     * Display a listing of businesses.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $authUser = $request->user('api');
        $authUserId = $authUser?->id;

        $query = Business::query()
            ->with(['user', 'province'])
            ->withCount('favorites')
            ->latest();

        if (! $authUser) {
            $query->where('status', 'active');
        } elseif (! $authUser->isDeveloperRole() && ! $authUser->isAdminRole()) {
            $query->where(function ($q) use ($authUserId): void {
                $q->where('status', 'active')
                    ->orWhere('user_id', $authUserId);
            });
        }

        if ($authUserId) {
            $query->withExists([
                'favorites as is_favorited' => fn ($q) => $q->where('user_id', $authUserId),
            ]);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('province_id')) {
            $query->where('province_id', $request->integer('province_id'));
        }

        if ($request->filled('category')) {
            $query->where('category', $request->string('category')->toString());
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->integer('user_id'));
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            });
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return BusinessResource::collection($query->paginate($perPage));
    }

    /**
     * Store a newly created business (always defaults to pending for admin approval).
     */
    public function store(StoreBusinessRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['user_id'] = $request->user()->id;
        $data['status'] = 'pending';

        $storedImages = [];

        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $image) {
                $storedImages[] = $image->store('businesses', 'public');
            }
        }

        $data['images'] = $storedImages;

        $business = Business::create($data)
            ->load(['user', 'province'])
            ->loadCount('favorites');

        $business->setAttribute('is_favorited', false);

        return (new BusinessResource($business))
            ->additional(['message' => 'Business submitted successfully and is pending approval.'])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Display the specified business along with related recommendations.
     */
    public function show(Request $request, Business $business): BusinessResource|JsonResponse
    {
        $authUser = $request->user('api');
        $authUserId = $authUser?->id;

        $canViewInactive = $authUser !== null
            && ($business->user_id === $authUserId || $authUser->isDeveloperRole() || $authUser->isAdminRole());

        if ($business->status !== 'active' && ! $canViewInactive) {
            return response()->json(['message' => 'Business not found.'], 404);
        }

        $limit = min(max($request->integer('recommendations_limit', 4), 1), 12);

        $recommendationsQuery = Business::query()
            ->with(['user', 'province'])
            ->withCount('favorites')
            ->where('status', 'active')
            ->whereKeyNot($business->id)
            ->orderByRaw(
                'CASE
                    WHEN province_id = ? AND category = ? THEN 3
                    WHEN province_id = ? THEN 2
                    WHEN category = ? THEN 1
                    ELSE 0
                END DESC',
                [
                    $business->province_id,
                    $business->category,
                    $business->province_id,
                    $business->category,
                ]
            )
            ->latest()
            ->limit($limit);

        if ($authUserId) {
            $recommendationsQuery->withExists([
                'favorites as is_favorited' => fn ($q) => $q->where('user_id', $authUserId),
            ]);
        }

        $recommendations = $recommendationsQuery->get();

        $business->load(['user', 'province'])->loadCount('favorites');
        $business->setAttribute(
            'is_favorited',
            $authUserId ? $business->favorites()->where('user_id', $authUserId)->exists() : false
        );

        return (new BusinessResource($business))
            ->additional([
                'recommendations' => BusinessResource::collection($recommendations),
            ]);
    }

    /**
     * Update the specified business.
     */
    public function update(UpdateBusinessRequest $request, Business $business): BusinessResource|JsonResponse
    {
        $user = $request->user();

        if (! $user->isDeveloperRole() && ! $user->isAdminRole() && ! $user->canEditStatus() && $business->user_id !== $user->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $data = $request->validated();

        if (array_key_exists('status', $data) && $data['status'] !== $business->status && ! $user->canEditStatus()) {
            return response()->json(['message' => 'You do not have permission to edit status.'], 403);
        }

        if ($request->hasFile('images')) {
            $this->deleteStoredImages($business->images ?? []);

            $storedImages = [];

            foreach ($request->file('images') as $image) {
                $storedImages[] = $image->store('businesses', 'public');
            }

            $data['images'] = $storedImages;
        }

        $business->update($data);

        $fresh = $business->fresh(['user', 'province'])
            ->loadCount('favorites');

        $fresh->setAttribute(
            'is_favorited',
            $fresh->favorites()->where('user_id', $user->id)->exists()
        );

        return (new BusinessResource($fresh))
            ->additional(['message' => 'Business updated successfully.']);
    }

    /**
     * Remove the specified business.
     */
    public function destroy(Request $request, Business $business): JsonResponse
    {
        $user = $request->user();

        if (! $user->isDeveloperRole() && ! $user->isAdminRole() && $business->user_id !== $user->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $this->deleteStoredImages($business->images ?? []);
        $business->delete();

        return response()->json([
            'message' => 'Business deleted successfully.',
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
