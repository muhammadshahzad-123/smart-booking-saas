<?php

namespace App\Http\Controllers;

use App\Models\Availability;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AvailabilityController extends Controller
{
    /**
     * Display the weekly schedule.
     * The TenantScope limits the query to the owner's business.
     */
    public function index()
    {
        if (! Auth::user()->business_id) {
            return redirect()->route('onboarding.index')->with('error', 'Business profile synchronization required.');
        }

        return Inertia::render('Admin/Availability', [
            'availabilities' => Availability::orderBy('day_of_week')->get(),
        ]);
    }

    /**
     * Update the weekly opening hours in one request.
     */
    public function update(Request $request)
    {
        $request->validate([
            'availabilities' => 'required|array',
            'availabilities.*.id' => 'required|integer|exists:availabilities,id',
            'availabilities.*.start_time' => 'required|date_format:H:i:s,H:i',
            'availabilities.*.end_time' => 'required|date_format:H:i:s,H:i',
            'availabilities.*.is_open' => 'required|boolean',
        ]);

        // A day that is open must close after it opens, otherwise it can never produce a slot.
        foreach ($request->availabilities as $index => $data) {
            if ($data['is_open'] && Carbon::parse($data['end_time'])->lte(Carbon::parse($data['start_time']))) {
                throw ValidationException::withMessages([
                    "availabilities.{$index}.end_time" => 'Closing time must be later than opening time.',
                ]);
            }
        }

        DB::transaction(function () use ($request) {
            foreach ($request->availabilities as $data) {
                // The tenant scope turns a foreign id into a 404 instead of a cross-tenant write.
                Availability::findOrFail($data['id'])->update([
                    'start_time' => $data['start_time'],
                    'end_time' => $data['end_time'],
                    'is_open' => $data['is_open'],
                ]);
            }
        });

        return redirect()->back()->with('message', 'Business hours updated successfully!');
    }
}
