<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\GenerateItineraryRequest;
use App\Http\Requests\Api\StoreItineraryRequest;
use App\Http\Requests\Api\UpdateItineraryRequest;
use App\Http\Resources\ItineraryResource;
use App\Models\Itinerary;
use App\Models\Province;
use App\Services\Ai\AiTripPlannerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class ItineraryController extends Controller
{
    /**
     * Display only the authenticated user's itineraries.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Itinerary::query()
            ->where('user_id', $request->user()->id)
            ->with(['user', 'items.attraction'])
            ->latest();

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where('title', 'like', "%{$search}%");
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return ItineraryResource::collection($query->paginate($perPage));
    }

    /**
     * Generate a trip plan using Google Gemini AI (with automatic fallback) and optionally save it.
     */
    public function generate(
        GenerateItineraryRequest $request,
        AiTripPlannerService $planner,
    ): JsonResponse {
        $validated = $request->validated();
        $province = ! empty($validated['province_id'])
            ? Province::query()->where('status', 'active')->findOrFail($validated['province_id'])
            : null;

        $plan = $planner->generate(
            province: $province,
            totalDays: isset($validated['total_days']) ? (int) $validated['total_days'] : null,
            budget: isset($validated['budget']) ? (float) $validated['budget'] : null,
            interests: $validated['interests'] ?? [],
            travelStyle: (string) ($validated['travel_style'] ?? 'balanced'),
            notes: $validated['notes'] ?? null,
            prompt: $validated['prompt'] ?? null,
        );

        if (count($plan['flat_items']) === 0) {
            $location = $province?->name ?? 'the selected destination';

            return response()->json([
                'message' => "No attractions available in {$location} to generate a trip plan.",
            ], 422);
        }

        $shouldSave = array_key_exists('save', $validated) ? (bool) $validated['save'] : true;

        $planMeta = [
            'source' => $plan['source'],
            'title' => $plan['title'],
            'summary' => $plan['summary'],
            'total_days' => $plan['total_days'],
            'budget' => $plan['budget'],
            'estimated_entrance_cost' => $plan['estimated_entrance_cost'],
            'days' => $plan['days'],
        ];

        if (! $shouldSave) {
            return response()->json([
                'message' => 'Trip plan generated successfully.',
                'saved' => false,
                'plan' => $planMeta,
            ]);
        }

        $itinerary = DB::transaction(function () use ($request, $plan): Itinerary {
            $itinerary = Itinerary::create([
                'user_id' => $request->user()->id,
                'title' => $plan['title'],
                'total_days' => $plan['total_days'],
                'budget' => $plan['budget'],
            ]);

            $itinerary->items()->createMany($plan['flat_items']);

            return $itinerary;
        });

        $itinerary->load(['user', 'items.attraction']);

        return (new ItineraryResource($itinerary))
            ->additional([
                'message' => 'Trip plan generated and saved successfully.',
                'saved' => true,
                'plan' => $planMeta,
            ])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Store a newly created itinerary (with optional items) for the authenticated user.
     */
    public function store(StoreItineraryRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $items = $validated['items'] ?? [];
        unset($validated['items']);
        $validated['user_id'] = $request->user()->id;

        $itinerary = DB::transaction(function () use ($validated, $items): Itinerary {
            $itinerary = Itinerary::create($validated);

            if (count($items) > 0) {
                $itinerary->items()->createMany($items);
            }

            return $itinerary;
        });

        $itinerary->load(['user', 'items.attraction']);

        return (new ItineraryResource($itinerary))
            ->additional(['message' => 'Itinerary created successfully.'])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Display the specified itinerary if it belongs to the authenticated user.
     */
    public function show(Request $request, Itinerary $itinerary): ItineraryResource|JsonResponse
    {
        if ($itinerary->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return new ItineraryResource($itinerary->load(['user', 'items.attraction']));
    }

    /**
     * Update the specified itinerary if it belongs to the authenticated user.
     */
    public function update(UpdateItineraryRequest $request, Itinerary $itinerary): ItineraryResource|JsonResponse
    {
        if ($itinerary->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validated();
        $hasItems = array_key_exists('items', $validated);
        $items = $validated['items'] ?? [];
        unset($validated['items']);

        DB::transaction(function () use ($itinerary, $validated, $hasItems, $items): void {
            if (count($validated) > 0) {
                $itinerary->update($validated);
            }

            if ($hasItems) {
                $itinerary->items()->delete();
                if (count($items) > 0) {
                    $itinerary->items()->createMany($items);
                }
            }
        });

        return (new ItineraryResource($itinerary->fresh(['user', 'items.attraction'])))
            ->additional(['message' => 'Itinerary updated successfully.']);
    }

    /**
     * Remove the specified itinerary if it belongs to the authenticated user.
     */
    public function destroy(Request $request, Itinerary $itinerary): JsonResponse
    {
        if ($itinerary->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $itinerary->delete();

        return response()->json([
            'message' => 'Itinerary deleted successfully.',
        ]);
    }
}
