<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Requests can be turned off where they are handled on another platform.
     * Installations that already use them keep them on.
     */
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table): void {
            $table->boolean('requests_enabled')->default(true);
        });

        $inUse = DB::table('checkout_requests')->exists();
        foreach (['assets', 'models', 'accessories', 'consumables', 'components', 'licenses'] as $table) {
            $inUse = $inUse || DB::table($table)->where('requestable', 1)->exists();
        }

        if (! $inUse) {
            DB::table('settings')->update(['requests_enabled' => false]);
        }
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table): void {
            $table->dropColumn('requests_enabled');
        });
    }
};
