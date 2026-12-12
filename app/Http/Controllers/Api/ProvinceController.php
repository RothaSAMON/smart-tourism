<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProvinceResource;
use App\Models\Province;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProvinceController extends Controller
{
    /**
     * Display a listing of provinces.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Province::query()
            ->where('status', 'active')
            ->withCount([
                'attractions',
                'events',
                'businesses' => fn ($q) => $q->where('status', 'active'),
            ])
            ->orderBy('name');

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('khmer_name', 'like', "%{$search}%")
                    ->orWhere('capital', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return ProvinceResource::collection($query->paginate($perPage));
    }

    /**
     * Display the specified province.
     */
    public function show(Province $province): ProvinceResource|JsonResponse
    {
        if ($province->status !== 'active') {
            return response()->json(['message' => 'Province not found.'], 404);
        }

        return new ProvinceResource($province->loadCount([
            'attractions',
            'events',
            'businesses' => fn ($q) => $q->where('status', 'active'),
        ]));
    }
}
