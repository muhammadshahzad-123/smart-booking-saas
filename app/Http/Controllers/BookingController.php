<?php

namespace App\Http\Controllers;

use App\Mail\BookingNotification;
use App\Models\Availability;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Scopes\TenantScope;
use App\Models\Service;
use App\Models\ServiceAddon;
use App\Models\Staff;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class BookingController extends Controller
{
    /**
     * Public booking landing page for a business.
     *
     * Public visitors (and owners of *other* businesses) must be able to read this
     * tenant's catalogue, so the tenant scope is bypassed explicitly and the
     * query is constrained by the business id instead.
     */
    public function showBookingPage(string $slug)
    {
        $business = Business::query()
            ->active()
            ->where('slug', $slug)
            ->firstOrFail();

        $services = Service::withoutGlobalScope(TenantScope::class)
            ->with('addons')
            ->where('business_id', $business->id)
            ->where('is_active', true)
            ->get();

        // Never expose staff e-mail addresses on a public page.
        $staff = Staff::withoutGlobalScope(TenantScope::class)
            ->where('business_id', $business->id)
            ->where('is_active', true)
            ->get(['id', 'business_id', 'name', 'role']);

        // After signing in, send guests back to the page they were booking from.
        if (! Auth::check()) {
            redirect()->setIntendedUrl(url()->current());
        }

        return Inertia::render('Booking/Create', [
            'business' => $business->only([
                'id', 'name', 'slug', 'description', 'logo', 'banner', 'address', 'phone',
            ]),
            'services' => $services,
            'staff' => $staff,
        ]);
    }

    /**
     * Admin dashboard: list bookings of the current tenant.
     * The TenantScope restricts the query to the owner's business.
     */
    public function adminIndex()
    {
        $user = Auth::user();

        if (! $user->business_id && ! $user->isSuperAdmin()) {
            return redirect()->route('onboarding.index');
        }

        $bookings = Booking::with(['user', 'service', 'staff', 'addons'])
            ->latest()
            ->get();

        return Inertia::render('Admin/Bookings', [
            'bookings' => $bookings,
        ]);
    }

    /**
     * Update a booking's status and/or reschedule it (calendar drag & drop).
     */
    public function updateStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(Booking::STATUSES)],
            'booking_date' => ['nullable', 'date'],
            'start_time' => ['nullable', 'date_format:H:i:s,H:i'],
        ]);

        // The tenant scope guarantees an owner can only load their own bookings.
        $booking = Booking::findOrFail($id);

        if (! empty($validated['booking_date']) && ! empty($validated['start_time'])) {
            $date = Carbon::parse($validated['booking_date'])->toDateString();
            $newStart = Carbon::parse($date . ' ' . $validated['start_time']);

            // Keep the booking's original length (it already includes any add-ons).
            $length = (int) abs(Carbon::parse($booking->start_time)->diffInMinutes(Carbon::parse($booking->end_time)));
            $newEnd = $newStart->copy()->addMinutes($length);

            if (! $newEnd->isSameDay($newStart)) {
                return redirect()->back()->withErrors(['message' => 'A booking must finish on the same day it starts.']);
            }

            $hasConflict = Booking::where('id', '!=', $booking->id)
                ->where('staff_id', $booking->staff_id)
                ->where('booking_date', $date)
                ->where('status', '!=', 'canceled')
                ->where('start_time', '<', $newEnd->format('H:i:s'))
                ->where('end_time', '>', $newStart->format('H:i:s'))
                ->exists();

            if ($hasConflict) {
                return redirect()->back()->withErrors(['message' => 'Staff collision detected at the target window.']);
            }

            $booking->update([
                'booking_date' => $date,
                'start_time' => $newStart->format('H:i:s'),
                'end_time' => $newEnd->format('H:i:s'),
            ]);
        }

        if (! empty($validated['status']) && $validated['status'] !== $booking->status) {
            $booking->update(['status' => $validated['status']]);

            if (in_array($booking->status, ['confirmed', 'canceled'], true)) {
                $this->notifyCustomer($booking);
            }
        }

        return redirect()->back()->with('message', 'Booking updated successfully.');
    }

    /**
     * Free time slots for one staff member on one day (public JSON endpoint).
     */
    public function getAvailableSlots(Request $request): JsonResponse
    {
        $businessId = (int) $request->input('business_id');

        $validated = $request->validate([
            'business_id' => ['required', 'integer', Rule::exists('businesses', 'id')->where('status', Business::STATUS_ACTIVE)],
            'date' => ['required', 'date', 'after_or_equal:today'],
            'service_id' => ['required', 'integer', Rule::exists('services', 'id')->where('business_id', $businessId)->where('is_active', true)],
            'staff_id' => ['required', 'integer', Rule::exists('staff', 'id')->where('business_id', $businessId)->where('is_active', true)],
            'addon_ids' => ['nullable', 'array'],
            'addon_ids.*' => ['integer'],
        ]);

        return response()->json($this->buildSlots(
            (int) $validated['business_id'],
            (int) $validated['service_id'],
            (int) $validated['staff_id'],
            $validated['date'],
            $validated['addon_ids'] ?? [],
        ));
    }

    /**
     * Store a booking made by an authenticated customer.
     */
    public function store(Request $request): RedirectResponse
    {
        $businessId = (int) $request->input('business_id');
        $serviceId = (int) $request->input('service_id');

        $validated = $request->validate([
            'business_id' => ['required', 'integer', Rule::exists('businesses', 'id')->where('status', Business::STATUS_ACTIVE)],
            'service_id' => ['required', 'integer', Rule::exists('services', 'id')->where('business_id', $businessId)->where('is_active', true)],
            'staff_id' => ['required', 'integer', Rule::exists('staff', 'id')->where('business_id', $businessId)->where('is_active', true)],
            'addon_ids' => ['nullable', 'array'],
            'addon_ids.*' => ['integer', Rule::exists('service_addons', 'id')->where('service_id', $serviceId)],
            'booking_date' => ['required', 'date', 'after_or_equal:today'],
            'start_time' => ['required', 'date_format:H:i:s,H:i'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $user = $request->user();
        $addonIds = array_values(array_unique($validated['addon_ids'] ?? []));
        $date = Carbon::parse($validated['booking_date'])->toDateString();
        $startTime = Carbon::parse($validated['start_time'])->format('H:i:s');

        $booking = DB::transaction(function () use ($validated, $user, $addonIds, $date, $startTime) {
            // Serialise concurrent bookings for the same specialist (row lock on MySQL/Postgres).
            Staff::withoutGlobalScope(TenantScope::class)
                ->whereKey($validated['staff_id'])
                ->lockForUpdate()
                ->first();

            // Re-run the slot engine: it covers opening hours, past times, add-on length and collisions.
            $slots = $this->buildSlots(
                (int) $validated['business_id'],
                (int) $validated['service_id'],
                (int) $validated['staff_id'],
                $date,
                $addonIds,
            );

            if (! collect($slots)->contains('time', $startTime)) {
                throw ValidationException::withMessages([
                    'time' => 'This time slot is no longer available. Please choose another one.',
                ]);
            }

            $service = Service::withoutGlobalScope(TenantScope::class)->findOrFail($validated['service_id']);
            $start = Carbon::parse($date . ' ' . $startTime);
            $end = $start->copy()->addMinutes($this->totalDuration($service, $addonIds));

            $booking = Booking::create([
                'business_id' => $validated['business_id'],
                'user_id' => $user->id,
                'service_id' => $validated['service_id'],
                'staff_id' => $validated['staff_id'],
                'booking_date' => $date,
                'start_time' => $start->format('H:i:s'),
                'end_time' => $end->format('H:i:s'),
                'status' => 'pending',
                'notes' => $validated['notes'] ?? null,
            ]);

            if ($addonIds) {
                $booking->addons()->attach($addonIds);
            }

            return $booking;
        });

        $this->notifyNewBooking($booking, $user->email);

        return redirect()->back()->with('message', 'Your appointment request has been received.');
    }

    /**
     * Build the list of bookable start times for a staff member on a given day.
     *
     * @param  array<int, int|string>  $addonIds
     * @return array<int, array{time: string, formatted: string}>
     */
    private function buildSlots(int $businessId, int $serviceId, int $staffId, string $date, array $addonIds = []): array
    {
        $day = Carbon::parse($date)->startOfDay();
        $dayString = $day->toDateString();

        $availability = Availability::withoutGlobalScope(TenantScope::class)
            ->where('business_id', $businessId)
            ->where('day_of_week', $day->dayOfWeek)
            ->first();

        if (! $availability || ! $availability->is_open || ! $availability->start_time || ! $availability->end_time) {
            return [];
        }

        $service = Service::withoutGlobalScope(TenantScope::class)
            ->where('business_id', $businessId)
            ->findOrFail($serviceId);

        $duration = $this->totalDuration($service, $addonIds);

        if ($duration < 1) {
            return [];
        }

        $windowStart = Carbon::parse($dayString . ' ' . $availability->start_time);
        $windowEnd = Carbon::parse($dayString . ' ' . $availability->end_time);
        $now = now();

        $booked = Booking::withoutGlobalScope(TenantScope::class)
            ->where('business_id', $businessId)
            ->where('staff_id', $staffId)
            ->where('booking_date', $dayString)
            ->where('status', '!=', 'canceled')
            ->get(['start_time', 'end_time'])
            ->map(fn ($b) => [
                'start' => Carbon::parse($dayString . ' ' . $b->start_time),
                'end' => Carbon::parse($dayString . ' ' . $b->end_time),
            ]);

        $slots = [];
        $cursor = $windowStart->copy();

        while ($cursor->copy()->addMinutes($duration)->lte($windowEnd)) {
            $slotEnd = $cursor->copy()->addMinutes($duration);

            $isPast = $cursor->lt($now);
            $isTaken = $booked->contains(fn ($b) => $cursor->lt($b['end']) && $slotEnd->gt($b['start']));

            if (! $isPast && ! $isTaken) {
                $slots[] = [
                    'time' => $cursor->format('H:i:s'),
                    'formatted' => $cursor->format('h:i A'),
                ];
            }

            $cursor->addMinutes($duration);
        }

        return $slots;
    }

    /**
     * Service length plus the length of every selected add-on that belongs to it.
     *
     * @param  array<int, int|string>  $addonIds
     */
    private function totalDuration(Service $service, array $addonIds): int
    {
        $extra = 0;

        if ($addonIds) {
            $extra = (int) ServiceAddon::whereIn('id', $addonIds)
                ->where('service_id', $service->id)
                ->sum('duration_minutes');
        }

        return (int) $service->duration_minutes + $extra;
    }

    /**
     * Let the customer and the business owner know about a new booking.
     * Mail problems must never break the booking itself.
     */
    private function notifyNewBooking(Booking $booking, string $customerEmail): void
    {
        try {
            $this->loadNotificationRelations($booking);

            Mail::to($customerEmail)->send(new BookingNotification($booking, 'customer'));

            if ($booking->business?->user?->email) {
                Mail::to($booking->business->user->email)->send(new BookingNotification($booking, 'admin'));
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Tell the customer when their booking is confirmed or canceled.
     */
    private function notifyCustomer(Booking $booking): void
    {
        try {
            $this->loadNotificationRelations($booking);

            if ($booking->user?->email) {
                Mail::to($booking->user->email)->send(new BookingNotification($booking, 'customer'));
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function loadNotificationRelations(Booking $booking): void
    {
        $booking->load([
            'business.user',
            'user',
            'service' => fn ($q) => $q->withoutGlobalScope(TenantScope::class),
            'staff' => fn ($q) => $q->withoutGlobalScope(TenantScope::class),
        ]);
    }
}
