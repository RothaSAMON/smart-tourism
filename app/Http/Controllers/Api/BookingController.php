<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreBookingRequest;
use App\Http\Requests\Api\UpdateBookingRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BookingController extends Controller
{
    /**
     * Display a listing of bookings scoped to the authenticated user.
     *
     * Supports `?scope=mine` (customer's own bookings) and `?scope=received`
     * (incoming booking requests for businesses owned by the user).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $scope = $request->string('scope')->toString();

        $query = Booking::query()
            ->with(['user', 'business.user'])
            ->latest();

        if ($scope === 'mine') {
            $query->where('user_id', $user->id);
        } elseif ($scope === 'received') {
            $query->whereHas('business', fn ($q) => $q->where('user_id', $user->id));
        } elseif (! $user->isDeveloperRole() && ! $user->isAdminRole()) {
            $query->where(function ($q) use ($user): void {
                $q->where('user_id', $user->id)
                    ->orWhereHas('business', fn ($bq) => $bq->where('user_id', $user->id));
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('user_id') && ($user->isDeveloperRole() || $user->isAdminRole())) {
            $query->where('user_id', $request->integer('user_id'));
        }

        if ($request->filled('business_id')) {
            $query->where('business_id', $request->integer('business_id'));
        }

        if ($request->filled('booking_date')) {
            $query->whereDate('booking_date', $request->string('booking_date')->toString());
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return BookingResource::collection($query->paginate($perPage));
    }

    /**
     * Display incoming booking requests for businesses owned by the authenticated Business Owner.
     */
    public function ownerBookings(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $query = Booking::query()
            ->with(['user', 'business.user'])
            ->whereHas('business', fn ($q) => $q->where('user_id', $user->id))
            ->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('business_id')) {
            $query->where('business_id', $request->integer('business_id'));
        }

        if ($request->filled('booking_date')) {
            $query->whereDate('booking_date', $request->string('booking_date')->toString());
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return BookingResource::collection($query->paginate($perPage));
    }

    /**
     * Store a newly created booking request (always defaults to pending).
     */
    public function store(StoreBookingRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $data['user_id'] = $user->id;
        $data['status'] = 'pending';
        $data['total_price'] = $data['total_price'] ?? 0;
        $data['contact_name'] = $data['contact_name'] ?? $user->name;
        $data['contact_phone'] = $data['contact_phone'] ?? $user->phone;
        $data['contact_email'] = $data['contact_email'] ?? $user->email;

        $booking = Booking::create($data)->load(['user', 'business.user']);

        return (new BookingResource($booking))
            ->additional(['message' => 'Booking request submitted successfully and is pending confirmation.'])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Display the specified booking (customer, business owner, or admin/developer).
     */
    public function show(Request $request, Booking $booking): BookingResource|JsonResponse
    {
        $booking->load(['user', 'business.user']);

        if (! $this->canViewBooking($request->user(), $booking)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return new BookingResource($booking);
    }

    /**
     * Update the specified booking.
     *
     * Customers may update their pending booking request details or cancel it.
     * Business owners (and Admin/Developer) may confirm/cancel, set final total_price, and add owner_notes.
     */
    public function update(UpdateBookingRequest $request, Booking $booking): BookingResource|JsonResponse
    {
        $user = $request->user();
        $booking->load('business');

        if (! $this->canViewBooking($user, $booking)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $data = $request->validated();
        $isBusinessManager = $this->canManageBusinessBooking($user, $booking);

        if (! $isBusinessManager) {
            if (($data['status'] ?? null) === 'confirmed') {
                return response()->json(['message' => 'Only the business owner can confirm a booking.'], 403);
            }

            if ($booking->status !== 'pending' && (($data['status'] ?? null) !== 'cancelled')) {
                return response()->json(['message' => 'Only pending bookings can be modified.'], 422);
            }

            unset($data['owner_notes'], $data['total_price']);
        }

        if (isset($data['status'])) {
            if ($data['status'] === 'confirmed') {
                $data['confirmed_at'] = now();
                $data['cancelled_at'] = null;
            } elseif ($data['status'] === 'cancelled') {
                $data['cancelled_at'] = now();
            }
        }

        $booking->update($data);

        return (new BookingResource($booking->fresh(['user', 'business.user'])))
            ->additional(['message' => 'Booking updated successfully.']);
    }

    /**
     * Confirm a booking request (business owner or admin/developer only).
     */
    public function confirm(Request $request, Booking $booking): BookingResource|JsonResponse
    {
        $booking->load('business');

        if (! $this->canManageBusinessBooking($request->user(), $booking)) {
            return response()->json(['message' => 'Only the business owner can confirm this booking.'], 403);
        }

        $validated = $request->validate([
            'total_price' => ['nullable', 'numeric', 'min:0'],
            'owner_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $updates = [
            'status' => 'confirmed',
            'confirmed_at' => now(),
            'cancelled_at' => null,
        ];

        if (array_key_exists('total_price', $validated) && $validated['total_price'] !== null) {
            $updates['total_price'] = $validated['total_price'];
        }

        if (array_key_exists('owner_notes', $validated)) {
            $updates['owner_notes'] = $validated['owner_notes'];
        }

        $booking->update($updates);

        return (new BookingResource($booking->fresh(['user', 'business.user'])))
            ->additional(['message' => 'Booking confirmed successfully.']);
    }

    /**
     * Cancel a booking request (customer, business owner, or admin/developer).
     */
    public function cancel(Request $request, Booking $booking): BookingResource|JsonResponse
    {
        $user = $request->user();
        $booking->load('business');

        if (! $this->canViewBooking($user, $booking)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'owner_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $updates = [
            'status' => 'cancelled',
            'cancelled_at' => now(),
        ];

        if ($this->canManageBusinessBooking($user, $booking) && array_key_exists('owner_notes', $validated)) {
            $updates['owner_notes'] = $validated['owner_notes'];
        }

        $booking->update($updates);

        return (new BookingResource($booking->fresh(['user', 'business.user'])))
            ->additional(['message' => 'Booking cancelled successfully.']);
    }

    /**
     * Remove the specified booking.
     */
    public function destroy(Request $request, Booking $booking): JsonResponse
    {
        $user = $request->user();
        $booking->load('business');

        if (! $this->canViewBooking($user, $booking)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $booking->delete();

        return response()->json([
            'message' => 'Booking deleted successfully.',
        ]);
    }

    private function canViewBooking(User $user, Booking $booking): bool
    {
        return $user->isDeveloperRole()
            || $user->isAdminRole()
            || $booking->user_id === $user->id
            || $booking->business?->user_id === $user->id;
    }

    private function canManageBusinessBooking(User $user, Booking $booking): bool
    {
        return $user->isDeveloperRole()
            || $user->isAdminRole()
            || $booking->business?->user_id === $user->id;
    }
}
