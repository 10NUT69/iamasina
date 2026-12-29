<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            foreach (['Monovolum', 'Cabriolet', 'Pick-up'] as $name) {
                if (! DB::table('caroserii')->where('nume', $name)->exists()) {
                    DB::table('caroserii')->insert(['nume' => $name]);
                }
            }

            if (! DB::table('tractiuni')->where('nume', '4x4')->exists()) {
                DB::table('tractiuni')->insert([
                    'nume' => '4x4',
                    'slug' => '4x4',
                    'sort_order' => (int) DB::table('tractiuni')->max('sort_order') + 1,
                ]);
            }
        });

        Cache::forget('iaauto:ajax:bodies:v1');
    }

    public function down(): void
    {
        // Keep catalogue IDs available to listings that may already reference them.
    }
};
