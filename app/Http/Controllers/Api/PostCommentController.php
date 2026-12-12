<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StorePostCommentRequest;
use App\Http\Resources\PostCommentResource;
use App\Models\Post;
use App\Models\PostComment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PostCommentController extends Controller
{
    /**
     * List comments for an active post.
     */
    public function index(Request $request, Post $post): AnonymousResourceCollection|JsonResponse
    {
        if ($post->status !== 'active') {
            return response()->json(['message' => 'Post not found.'], 404);
        }

        $perPage = min(max($request->integer('per_page', 20), 1), 100);

        $comments = $post->comments()
            ->with('user.userAddon')
            ->latest()
            ->paginate($perPage);

        return PostCommentResource::collection($comments);
    }

    /**
     * Add a comment to an active post.
     */
    public function store(StorePostCommentRequest $request, Post $post): JsonResponse
    {
        if ($post->status !== 'active') {
            return response()->json(['message' => 'Post not found.'], 404);
        }

        $comment = $post->comments()->create([
            'user_id' => $request->user()->id,
            'body' => $request->validated()['body'],
        ])->load('user.userAddon');

        return (new PostCommentResource($comment))
            ->additional([
                'message' => 'Comment added successfully.',
                'comments_count' => $post->comments()->count(),
            ])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Delete a comment (comment author, post owner, or Developer/Admin).
     */
    public function destroy(Request $request, Post $post, PostComment $comment): JsonResponse
    {
        $user = $request->user();

        if (
            ! $user->isDeveloperRole()
            && ! $user->isAdminRole()
            && $comment->user_id !== $user->id
            && $post->user_id !== $user->id
        ) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $comment->delete();

        return response()->json([
            'message' => 'Comment deleted successfully.',
            'comments_count' => $post->comments()->count(),
        ]);
    }
}
