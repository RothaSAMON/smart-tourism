<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CategoryController extends Controller
{
    /**
     * Display a listing of categories.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Category::query()
            ->where('status', 'active')
            ->withCount('attractions')
            ->orderBy('name');

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return CategoryResource::collection($query->paginate($perPage));
    }

    /**
     * Display the specified category.
     */
    public function show(Category $category): CategoryResource|JsonResponse
    {
        if ($category->status !== 'active') {
            return response()->json(['message' => 'Category not found.'], 404);
        }

        return new CategoryResource($category->loadCount('attractions'));
    }
}
