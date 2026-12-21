<?php

namespace App\Http\Controllers;

use App\Models\Business;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class OnboardingController extends Controller
{
    /**
     * Show the onboarding form.
     */
    public function index(Request $request): Response|RedirectResponse
    {
        if ($this->hasNoUseForOnboarding($request)) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('Admin/Onboarding');
    }

    /**
     * Create the business (tenant), link it to its owner and seed default opening hours.
     */
    public function store(Request $request): RedirectResponse
    {
        if ($this->hasNoUseForOnboarding($request)) {
            return redirect()->route('dashboard');
        }

        // Normalise first so the uniqueness check runs against the value we actually store.
        $request->merge(['slug' => Str::slug((string) $request->input('slug'))]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'alpha_dash', 'max:255', 'unique:businesses,slug'],
        ]);

        $user = $request->user();

        DB::transaction(function () use ($user, $validated) {
            $business = Business::create([
                'user_id' => $user->id,
                'name' => $validated['name'],
                'slug' => $validated['slug'],
                'status' => Business::STATUS_ACTIVE,
            ]);

            // The tenant scope keys everything off users.business_id, so it must be set here.
            $user->forceFill([
                'role' => 'owner',
                'business_id' => $business->id,
            ])->save();

            // Default opening hours for each day of the week (0 = Sunday ... 6 = Saturday).
            for ($day = 0; $day <= 6; $day++) {
                $business->availabilities()->create([
                    'day_of_week' => $day,
                    'start_time' => '09:00:00',
                    'end_time' => '17:00:00',
                    'is_open' => true,
                ]);
            }
        });

        return redirect()->route('dashboard')->with('success', 'Business profile and schedule initialized successfully!');
    }

    /**
     * Super admins never own a business, and users who already have one are done.
     */
    private function hasNoUseForOnboarding(Request $request): bool
    {
        $user = $request->user();

        return $user->isSuperAdmin() || $user->business()->exists();
    }
}
