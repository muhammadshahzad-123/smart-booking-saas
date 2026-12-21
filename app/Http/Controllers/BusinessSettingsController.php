<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class BusinessSettingsController extends Controller
{
    /**
     * Render the settings page.
     */
    public function edit()
    {
        $business = Auth::user()->business;

        if (! $business) {
            return redirect()->route('onboarding.index');
        }

        return Inertia::render('Admin/Settings/Edit', [
            'business' => $business,
        ]);
    }

    /**
     * Update the business profile, logo and banner.
     */
    public function update(Request $request): RedirectResponse
    {
        $business = Auth::user()->business;

        if (! $business) {
            return redirect()->route('onboarding.index');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'address' => 'nullable|string|max:500',
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'banner' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);

        // Images are only touched when a new file is uploaded. The form always sends
        // `logo: null` / `banner: null` otherwise, which must NOT wipe the stored image.
        $data = collect($validated)->except(['logo', 'banner'])->all();

        if ($request->hasFile('logo')) {
            if ($business->logo) {
                Storage::disk('public')->delete($business->logo);
            }
            $data['logo'] = $request->file('logo')->store('assets/logos', 'public');
        }

        if ($request->hasFile('banner')) {
            if ($business->banner) {
                Storage::disk('public')->delete($business->banner);
            }
            $data['banner'] = $request->file('banner')->store('assets/banners', 'public');
        }

        $business->update($data);

        return redirect()->back()->with('success', 'Business profile updated successfully.');
    }
}
