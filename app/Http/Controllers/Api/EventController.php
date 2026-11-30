<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EventResource;
use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class EventController extends Controller
{
    /**
     * Display a listing of events.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Event::query()
            ->with('province')
            ->orderBy('start_date');

        if ($request->filled('province_id')) {
            $query->where('province_id', $request->integer('province_id'));
        }

        if ($request->boolean('upcoming')) {
            $query->whereDate('end_date', '>=', now()->toDateString());
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($q) use ($search): void {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return EventResource::collection($query->paginate($perPage));
    }

    /**
     * Display the specified event.
     */
    public function show(Event $event): EventResource
    {
        return new EventResource($event->load('province'));
    }
}
