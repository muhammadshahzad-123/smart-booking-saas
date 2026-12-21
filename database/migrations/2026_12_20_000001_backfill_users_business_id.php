<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owners created through the onboarding form before it stored `users.business_id`
 * ended up with a business but no tenant key, so the tenant scope hid all of their
 * data. Link every such owner to the business they own.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('businesses')
            ->select(['id', 'user_id'])
            ->orderBy('id')
            ->each(function ($business) {
                DB::table('users')
                    ->where('id', $business->user_id)
                    ->whereNull('business_id')
                    ->update(['business_id' => $business->id]);
            });
    }

    public function down(): void
    {
        // Data repair only; nothing to undo.
    }
};
