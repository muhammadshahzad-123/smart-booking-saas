<?php

namespace App\Http\Controllers;

use App\Mail\BookingNotification;
use App\Models\Scopes\TenantScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Carbon\Carbon;
use Inertia\Response;
use Illuminate\Http\RedirectResponse;

/**
 * Class CustomerDashboardController
 * 
 * This controller serves as the primary intelligence node for the Client Portal (My Agenda).
 * It manages the retrieval of synchronized booking packets and handles the 
 * termination protocols for active customer reservations.
 */
class CustomerDashboardController extends Controller
{
    /**
     * Display the Client's Personal Agenda.
     * 
     * Scenario:
     * The system identifies the authenticated client node and retrieves all associated
     * reservation packets. It eager-loads business identities, service SKUs, and 
     * assigned specialists to provide a high-density operational view. 
     * 
     * Workflow:
     * 1. Extract session packets via Eloquent relations.
     * 2. Map raw database records into sanitized tactical data objects.
     * 3. Calculate operational stats (Active vs. Total throughput).
     */
    public function index(): Response
    {
        $user = auth()->user();

        // Retrieve and transform historical and upcoming session packets.
        $bookings = $user->bookings()
            ->with(['business', 'service', 'staff'])
            ->latest()
            ->get()
            ->map(function ($booking) {
                return [
                    'id' => $booking->id,
                    'business_name' => $booking->business->name,
                    'business_slug' => $booking->business->slug, // Required for Re-booking UI
                    'service_name' => $booking->service->name,
                    'staff_name' => $booking->staff->name ?? 'Any Specialist',
                    'date' => Carbon::parse($booking->booking_date)->format('M d, Y'),
                    'time' => Carbon::parse($booking->start_time)->format('h:i A'),
                    'status' => ucfirst($booking->status),
                    // Upcoming = still active (not canceled/completed) and dated today or later.
                    'is_upcoming' => ! in_array($booking->status, ['canceled', 'completed'], true)
                        && Carbon::parse($booking->booking_date)->greaterThanOrEqualTo(Carbon::today()),
                ];
            });

        return Inertia::render('Customer/Dashboard', [
            'bookings' => $bookings,
            'stats' => [
                'total' => $bookings->count(),
                'upcoming' => $bookings->where('is_upcoming', true)->count(),
            ]
        ]);
    }

    /**
     * Terminate an active reservation packet.
     * 
     * Scenario:
     * A client requests the immediate cancellation of a scheduled session. 
     * The system must verify ownership of the packet and ensure it is not already 
     * in a terminated state before executing the status transition.
     * 
     * Workflow:
     * 1. Fetch record strictly through the user's relationship for security (Ownership Handshake).
     * 2. Validate that the packet is not already marked as 'canceled'.
     * 3. Transition the status to 'canceled' to re-quantize specialist availability.
     */
    public function cancel($id): RedirectResponse
    {
        $user = auth()->user();

        // Secure Handshake: Ensure the node belongs to the authenticated user.
        // Only open reservations can be canceled (not completed or already canceled ones).
        $booking = $user->bookings()
            ->whereIn('status', ['pending', 'confirmed'])
            ->findOrFail($id);

        if (Carbon::parse($booking->booking_date . ' ' . $booking->start_time)->isPast()) {
            return redirect()->back()->with('error', 'Past appointments can no longer be canceled.');
        }

        $booking->update(['status' => 'canceled']);

        // Let the business owner know the slot is free again. Mail issues must not block the cancellation.
        try {
            $booking->load([
                'business.user',
                'user',
                'service' => fn ($q) => $q->withoutGlobalScope(TenantScope::class),
                'staff' => fn ($q) => $q->withoutGlobalScope(TenantScope::class),
            ]);

            if ($booking->business?->user?->email) {
                Mail::to($booking->business->user->email)->send(new BookingNotification($booking, 'admin'));
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return redirect()->back()->with('message', 'Your appointment has been canceled.');
    }
}