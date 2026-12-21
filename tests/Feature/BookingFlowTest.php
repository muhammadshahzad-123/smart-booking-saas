<?php

namespace Tests\Feature;

use App\Models\Availability;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingFlowTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;
    private Service $service;
    private Staff $staff;
    private string $date;

    protected function setUp(): void
    {
        parent::setUp();

        $owner = User::factory()->create(['role' => 'owner']);
        $this->business = Business::create(['user_id' => $owner->id, 'name' => 'Studio', 'slug' => 'studio']);
        $owner->update(['business_id' => $this->business->id]);

        for ($day = 0; $day <= 6; $day++) {
            Availability::create([
                'business_id' => $this->business->id,
                'day_of_week' => $day,
                'start_time' => '09:00:00',
                'end_time' => '17:00:00',
                'is_open' => true,
            ]);
        }

        $this->service = Service::create([
            'business_id' => $this->business->id,
            'name' => 'Cut',
            'duration_minutes' => 60,
            'price' => 40,
            'is_active' => true,
        ]);

        $this->staff = Staff::create(['business_id' => $this->business->id, 'name' => 'Sam', 'is_active' => true]);
        $this->date = now()->addDay()->toDateString();
    }

    private function slotParams(array $overrides = []): array
    {
        return array_merge([
            'business_id' => $this->business->id,
            'service_id' => $this->service->id,
            'staff_id' => $this->staff->id,
            'date' => $this->date,
        ], $overrides);
    }

    public function test_booked_slot_disappears_and_staff_is_saved(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);

        $this->actingAs($customer)->post('/booking/store', $this->slotParams([
            'booking_date' => $this->date,
            'start_time' => '09:00:00',
        ]))->assertSessionHasNoErrors();

        $booking = Booking::withoutGlobalScopes()->firstOrFail();
        $this->assertSame($this->staff->id, $booking->staff_id);

        $times = collect($this->getJson('/api/available-slots?' . http_build_query($this->slotParams()))->json())->pluck('time');
        $this->assertFalse($times->contains('09:00:00'));
        $this->assertTrue($times->contains('10:00:00'));
    }

    public function test_same_slot_cannot_be_booked_twice(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $payload = $this->slotParams(['booking_date' => $this->date, 'start_time' => '09:00:00']);

        $this->actingAs($customer)->post('/booking/store', $payload);
        $this->actingAs($customer)->post('/booking/store', $payload)->assertSessionHasErrors('time');

        $this->assertSame(1, Booking::withoutGlobalScopes()->count());
    }

    public function test_service_from_another_business_is_rejected(): void
    {
        $otherOwner = User::factory()->create(['role' => 'owner']);
        $other = Business::create(['user_id' => $otherOwner->id, 'name' => 'Other', 'slug' => 'other']);
        $foreignService = Service::create([
            'business_id' => $other->id, 'name' => 'Foreign', 'duration_minutes' => 30, 'price' => 10, 'is_active' => true,
        ]);

        $customer = User::factory()->create(['role' => 'customer']);

        $this->actingAs($customer)->post('/booking/store', $this->slotParams([
            'service_id' => $foreignService->id,
            'booking_date' => $this->date,
            'start_time' => '09:00:00',
        ]))->assertSessionHasErrors('service_id');
    }

    public function test_public_booking_page_does_not_leak_staff_emails(): void
    {
        $this->staff->update(['email' => 'secret@example.com']);

        $this->get('/b/studio')->assertOk()->assertDontSee('secret@example.com');
    }

    public function test_saving_settings_without_new_images_keeps_the_logo(): void
    {
        $owner = $this->business->user;
        $this->business->update(['logo' => 'assets/logos/keep.png']);

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post('/admin/settings', ['name' => 'Studio Renamed', 'description' => 'Hello', 'logo' => null, 'banner' => null])
            ->assertSessionHasNoErrors();

        $this->business->refresh();
        $this->assertSame('assets/logos/keep.png', $this->business->logo);
        $this->assertSame('Hello', $this->business->description);
    }
}
