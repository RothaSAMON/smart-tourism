<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StorePostRequest;
use App\Http\Requests\Api\UpdatePostRequest;
use App\Http\Resources\PostResource;
use App\Models\Post;
use App\Models\PostLike;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;

class PostController extends Controller
{
    /**
     * Display the community feed of active posts.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $authUser = $request->user('api');
        $authUserId = $authUser?->id;

        $query = Post::query()
            ->with(['user.userAddon', 'province', 'attraction'])
            ->withCount(['likes', 'comments'])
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
                'likes as is_liked' => fn ($q) => $q->where('user_id', $authUserId),
            ]);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->integer('user_id'));
        }

        if ($request->filled('province_id')) {
            $query->where('province_id', $request->integer('province_id'));
        }

        if ($request->filled('attraction_id')) {
            $query->where('attraction_id', $request->integer('attraction_id'));
        }

        if ($request->filled('hashtag')) {
            $tag = ltrim($request->string('hashtag')->trim()->toString(), '#');
            $query->whereJsonContains('hashtags', $tag);
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where('caption', 'like', "%{$search}%");
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return PostResource::collection($query->paginate($perPage));
    }

    /**
     * Create a new community post with photos, caption, and hashtags.
     */
    public function store(StorePostRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['user_id'] = $request->user()->id;
        $data['status'] = 'active';
        $data['hashtags'] = $this->extractHashtags($data['caption'], $data['hashtags'] ?? []);

        $storedImages = [];

        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $image) {
                $storedImages[] = $image->store('posts', 'public');
            }
        }

        $data['images'] = $storedImages;

        $post = Post::create($data)
            ->load(['user.userAddon', 'province', 'attraction'])
            ->loadCount(['likes', 'comments']);

        $post->setAttribute('is_liked', false);

        return (new PostResource($post))
            ->additional(['message' => 'Post created successfully.'])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Display a single active community post with its comments.
     */
    public function show(Request $request, Post $post): PostResource|JsonResponse
    {
        $authUser = $request->user('api');

        $canViewHidden = $authUser !== null
            && ($post->user_id === $authUser->id || $authUser->isDeveloperRole() || $authUser->isAdminRole());

        if ($post->status !== 'active' && ! $canViewHidden) {
            return response()->json(['message' => 'Post not found.'], 404);
        }

        $post->load([
            'user.userAddon',
            'province',
            'attraction',
            'comments' => fn ($q) => $q->with('user.userAddon')->latest(),
        ])->loadCount(['likes', 'comments']);

        $post->setAttribute(
            'is_liked',
            $authUser ? $post->likes()->where('user_id', $authUser->id)->exists() : false
        );

        return new PostResource($post);
    }

    /**
     * Update the specified post (only creator or Developer/Admin).
     */
    public function update(UpdatePostRequest $request, Post $post): PostResource|JsonResponse
    {
        $user = $request->user();

        if (! $user->isDeveloperRole() && ! $user->isAdminRole() && ! $user->canEditStatus() && $post->user_id !== $user->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $data = $request->validated();

        if (array_key_exists('status', $data) && $data['status'] !== $post->status && ! $user->canEditStatus()) {
            return response()->json(['message' => 'You do not have permission to edit status.'], 403);
        }

        if (array_key_exists('caption', $data) || array_key_exists('hashtags', $data)) {
            $data['hashtags'] = $this->extractHashtags(
                $data['caption'] ?? $post->caption,
                $data['hashtags'] ?? ($post->hashtags ?? [])
            );
        }

        if ($request->hasFile('images')) {
            $this->deleteStoredImages($post->images ?? []);

            $storedImages = [];

            foreach ($request->file('images') as $image) {
                $storedImages[] = $image->store('posts', 'public');
            }

            $data['images'] = $storedImages;
        }

        $post->update($data);

        $fresh = $post->fresh(['user.userAddon', 'province', 'attraction'])
            ->loadCount(['likes', 'comments']);

        $fresh->setAttribute(
            'is_liked',
            $fresh->likes()->where('user_id', $user->id)->exists()
        );

        return (new PostResource($fresh))
            ->additional(['message' => 'Post updated successfully.']);
    }

    /**
     * Delete the specified post (only creator or Developer/Admin).
     */
    public function destroy(Request $request, Post $post): JsonResponse
    {
        $user = $request->user();

        if (! $user->isDeveloperRole() && ! $user->isAdminRole() && $post->user_id !== $user->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $this->deleteStoredImages($post->images ?? []);
        $post->delete();

        return response()->json([
            'message' => 'Post deleted successfully.',
        ]);
    }

    /**
     * Toggle like/unlike on an active post for the authenticated user.
     */
    public function toggleLike(Request $request, Post $post): JsonResponse
    {
        if ($post->status !== 'active') {
            return response()->json(['message' => 'Post not found.'], 404);
        }

        $userId = $request->user()->id;

        $existing = PostLike::where('post_id', $post->id)
            ->where('user_id', $userId)
            ->first();

        if ($existing) {
            $existing->delete();
            $liked = false;
        } else {
            PostLike::create([
                'post_id' => $post->id,
                'user_id' => $userId,
            ]);
            $liked = true;
        }

        return response()->json([
            'message' => $liked ? 'Post liked.' : 'Post unliked.',
            'liked' => $liked,
            'likes_count' => $post->likes()->count(),
        ]);
    }

    /**
     * Normalize explicit hashtags and merge any `#hashtag` found in the caption.
     *
     * @param  array<int, string>  $explicitHashtags
     * @return array<int, string>
     */
    private function extractHashtags(string $caption, array $explicitHashtags = []): array
    {
        preg_match_all('/#([\p{L}\p{N}_]+)/u', $caption, $matches);
        $inlineTags = $matches[1] ?? [];

        $combined = array_merge($explicitHashtags, $inlineTags);

        $normalized = [];

        foreach ($combined as $tag) {
            $clean = ltrim(trim((string) $tag), '#');

            if ($clean !== '') {
                $normalized[] = $clean;
            }
        }

        return array_values(array_unique($normalized));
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
