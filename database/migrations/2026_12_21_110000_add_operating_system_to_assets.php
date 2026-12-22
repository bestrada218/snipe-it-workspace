<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The operating system used to be the TTT suffix of the asset tag. */
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table): void {
            $table->string('operating_system', 60)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table): void {
            $table->dropColumn('operating_system');
        });
    }
};
