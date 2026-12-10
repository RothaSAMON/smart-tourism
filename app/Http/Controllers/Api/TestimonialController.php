<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TestimonialResource;
use App\Models\Testimonial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TestimonialController extends Controller
{
    /**
     * Display a listing of active customer testimonials.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Testimonial::query()
            ->where('status', 'active')
            ->latest();

        if ($request->filled('rating')) {
            $query->where('rating', $request->integer('rating'));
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

        return TestimonialResource::collection($query->paginate($perPage));
    }

    /**
     * Display the specified active customer testimonial.
     */
    public function show(Testimonial $testimonial): TestimonialResource|JsonResponse
    {
        if ($testimonial->status !== 'active') {
            return response()->json(['message' => 'Testimonial not found.'], 404);
        }

        return new TestimonialResource($testimonial);
    }
}
