<?php

namespace Tests\Feature;

use App\Enums\UserStatusEnum;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Province;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    private function createActiveUser(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'status' => UserStatusEnum::ACTIVE->value,
            'phone' => '012345678',
        ], $overrides));
    }

    private function createBusiness(User $owner): Business
    {
        $province = Province::create([
            'name' => 'Siem Reap',
            'description' => 'Home of Angkor Wat',
            'image' => 'images/seeder/provinces/siem-reap.jpg',
        ]);

        return Business::create([
            'user_id' => $owner->id,
            'province_id' => $province->id,
            'category' => 'Hotel',
            'name' => 'Angkor Boutique Hotel',
            'address' => 'Pub Street, Siem Reap',
            'phone' => '099887766',
            'website' => 'https://example.com',
            'status' => 'active',
        ]);
    }

    public function test_customer_can_submit_booking_request_with_contact_info_and_notes(): void
    {
        $owner = $this->createActiveUser(['name' => 'Hotel Owner', 'phone' => '099111222']);
        $customer = $this->createActiveUser(['name' => 'Sokha', 'phone' => '012999888']);
        $business = $this->createBusiness($owner);

        Passport::actingAs($customer, [], 'api');

        $bookingDate = now()->addDays(3)->toDateString();

        $this->postJson('/api/bookings', [
            'business_id' => $business->id,
            'booking_date' => $bookingDate,
            'people' => 4,
            'notes' => 'Need 2 rooms with airport pickup. Please call me.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.user_id', $customer->id)
            ->assertJsonPath('data.business_id', $business->id)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.total_price', 0)
            ->assertJsonPath('data.contact_name', 'Sokha')
            ->assertJsonPath('data.contact_phone', '012999888')
            ->assertJsonPath('data.contact_email', $customer->email)
            ->assertJsonPath('data.notes', 'Need 2 rooms with airport pickup. Please call me.')
            ->assertJsonPath('data.business.phone', '099887766');

        $this->assertDatabaseHas('bookings', [
            'user_id' => $customer->id,
            'business_id' => $business->id,
            'status' => 'pending',
            'people' => 4,
            'contact_phone' => '012999888',
        ]);
    }

    public function test_business_owner_can_view_incoming_requests_and_confirm_after_deal(): void
    {
        $owner = $this->createActiveUser(['name' => 'Hotel Owner']);
        $customer = $this->createActiveUser(['name' => 'Dara', 'phone' => '015777666']);
        $business = $this->createBusiness($owner);

        $booking = Booking::create([
            'user_id' => $customer->id,
            'business_id' => $business->id,
            'contact_name' => 'Dara',
            'contact_phone' => '015777666',
            'contact_email' => $customer->email,
            'booking_date' => now()->addDays(5)->toDateString(),
            'people' => 2,
            'total_price' => 0,
            'notes' => 'Deluxe room for 2 nights',
            'status' => 'pending',
        ]);

        Passport::actingAs($owner, [], 'api');

        // Owner sees incoming request with customer phone & notes
        $this->getJson('/api/owner/bookings')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $booking->id)
            ->assertJsonPath('data.0.contact_phone', '015777666')
            ->assertJsonPath('data.0.notes', 'Deluxe room for 2 nights');

        // Also works via ?scope=received
        $this->getJson('/api/bookings?scope=received')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // After phone call deal, owner confirms booking with agreed price & notes
        $this->postJson("/api/bookings/{$booking->id}/confirm", [
            'total_price' => 120.50,
            'owner_notes' => 'Confirmed by phone. Deposit received.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.total_price', 120.5)
            ->assertJsonPath('data.owner_notes', 'Confirmed by phone. Deposit received.');

        $booking->refresh();
        $this->assertSame('confirmed', $booking->status);
        $this->assertNotNull($booking->confirmed_at);
    }

    public function test_customer_cannot_confirm_own_booking_but_can_edit_pending_or_cancel(): void
    {
        $owner = $this->createActiveUser();
        $customer = $this->createActiveUser();
        $business = $this->createBusiness($owner);

        $booking = Booking::create([
            'user_id' => $customer->id,
            'business_id' => $business->id,
            'contact_name' => $customer->name,
            'contact_phone' => '012345678',
            'booking_date' => now()->addDays(4)->toDateString(),
            'people' => 2,
            'total_price' => 0,
            'status' => 'pending',
        ]);

        Passport::actingAs($customer, [], 'api');

        // Customer cannot confirm via confirm endpoint
        $this->postJson("/api/bookings/{$booking->id}/confirm")
            ->assertForbidden();

        // Customer cannot confirm via update endpoint
        $this->putJson("/api/bookings/{$booking->id}", [
            'status' => 'confirmed',
        ])
            ->assertForbidden();

        // Customer can update pending details
        $this->putJson("/api/bookings/{$booking->id}", [
            'people' => 3,
            'contact_phone' => '088123456',
            'notes' => 'Updated to 3 guests',
        ])
            ->assertOk()
            ->assertJsonPath('data.people', 3)
            ->assertJsonPath('data.contact_phone', '088123456');

        // Customer can cancel booking
        $this->postJson("/api/bookings/{$booking->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $booking->refresh();
        $this->assertSame('cancelled', $booking->status);
        $this->assertNotNull($booking->cancelled_at);
    }

    public function test_unrelated_user_cannot_view_or_modify_others_booking(): void
    {
        $owner = $this->createActiveUser();
        $customer = $this->createActiveUser();
        $stranger = $this->createActiveUser();
        $business = $this->createBusiness($owner);

        $booking = Booking::create([
            'user_id' => $customer->id,
            'business_id' => $business->id,
            'booking_date' => now()->addDays(4)->toDateString(),
            'people' => 2,
            'total_price' => 50,
            'status' => 'pending',
        ]);

        Passport::actingAs($stranger, [], 'api');

        $this->getJson('/api/bookings')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson("/api/bookings/{$booking->id}")->assertForbidden();
        $this->putJson("/api/bookings/{$booking->id}", ['people' => 5])->assertForbidden();
        $this->postJson("/api/bookings/{$booking->id}/confirm")->assertForbidden();
        $this->postJson("/api/bookings/{$booking->id}/cancel")->assertForbidden();
        $this->deleteJson("/api/bookings/{$booking->id}")->assertForbidden();
    }
}
