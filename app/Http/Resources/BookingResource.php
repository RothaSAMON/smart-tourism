<?php

namespace App\Http\Resources;

use App\Models\Booking;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Booking
 */
class BookingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'business_id' => $this->business_id,
            'contact_name' => $this->contact_name ?? ($this->relationLoaded('user') ? $this->user?->name : null),
            'contact_phone' => $this->contact_phone ?? ($this->relationLoaded('user') ? $this->user?->phone : null),
            'contact_email' => $this->contact_email ?? ($this->relationLoaded('user') ? $this->user?->email : null),
            'customer' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                'phone' => $this->user->phone,
            ]),
            'business' => $this->whenLoaded('business', fn () => [
                'id' => $this->business->id,
                'user_id' => $this->business->user_id,
                'name' => $this->business->name,
                'category' => $this->business->category,
                'phone' => $this->business->phone,
                'address' => $this->business->address,
                'website' => $this->business->website,
                'owner' => $this->business->relationLoaded('user') && $this->business->user ? [
                    'id' => $this->business->user->id,
                    'name' => $this->business->user->name,
                    'phone' => $this->business->user->phone,
                    'email' => $this->business->user->email,
                ] : null,
            ]),
            'booking_date' => $this->booking_date?->toDateString(),
            'people' => (int) $this->people,
            'total_price' => (float) $this->total_price,
            'notes' => $this->notes,
            'owner_notes' => $this->owner_notes,
            'status' => $this->status,
            'confirmed_at' => $this->confirmed_at?->toISOString(),
            'cancelled_at' => $this->cancelled_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
