<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fixed assets can be registered with only their location and type, and
     * completed later. Until then they use a placeholder model.
     */
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table): void {
            $table->boolean('details_pending')->default(false)->index();
        });
        Schema::table('models', function (Blueprint $table): void {
            $table->boolean('is_placeholder')->default(false);
        });

        if (DB::table('status_labels')->where('workflow_key', 'details')->exists()) {
            return;
        }

        $name = 'Pending Details';
        for ($suffix = 2; DB::table('status_labels')->whereNull('deleted_at')->where('name', $name)->exists(); $suffix++) {
            $name = 'Pending Details ('.$suffix.')';
        }
        DB::table('status_labels')->insert([
            'workflow_key' => 'details',
            'name' => $name,
            'notes' => 'Registered with its location and type. Model and other details are missing.',
            'deployable' => 0,
            'pending' => 1,
            'archived' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table): void {
            $table->dropIndex(['details_pending']);
            $table->dropColumn('details_pending');
        });
        Schema::table('models', function (Blueprint $table): void {
            $table->dropColumn('is_placeholder');
        });
    }
};
