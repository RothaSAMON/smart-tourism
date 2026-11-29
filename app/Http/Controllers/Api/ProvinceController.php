<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProvinceResource;
use App\Models\Province;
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
            ->withCount(['attractions', 'events', 'businesses'])
            ->orderBy('name');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return ProvinceResource::collection($query->paginate($perPage));
    }

    /**
     * Display the specified province.
     */
    public function show(Province $province): ProvinceResource
    {
        return new ProvinceResource($province->loadCount(['attractions', 'events', 'businesses']));
    }
}
