<?php

use App\Services\AssetTagSequence;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Asset tags numbered per location (XX-LL-PP-KKK). Nothing changes for
     * existing tags: they keep their numbers in the empty scope, and the
     * format stays "global" until an administrator switches it.
     */
    public function up(): void
    {
        Schema::create('asset_tag_states', function (Blueprint $table): void {
            $table->id();
            $table->char('code', 2)->unique();
            $table->string('name', 60);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('asset_tag_sites', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('state_id');
            $table->string('code', 100);
            $table->unsignedInteger('location_id')->index();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['state_id', 'code']);
        });

        // Tags an item had before, so an old printed label still finds it.
        Schema::create('asset_tag_aliases', function (Blueprint $table): void {
            $table->id();
            $table->string('item_type');
            $table->unsignedInteger('item_id');
            $table->string('tag')->index();
            $table->timestamp('created_at')->nullable();
            $table->index(['item_type', 'item_id']);
        });

        Schema::table('settings', function (Blueprint $table): void {
            $table->string('asset_tag_format', 16)->default('global');
        });

        Schema::table('asset_tag_sequences', function (Blueprint $table): void {
            $table->string('scope', 110)->default('');
            $table->dropUnique(['sequence']);
            $table->unique(['scope', 'sequence']);
        });

        // Tags that already happened to be written as XX-LL-PP-KKK.
        foreach (AssetTagSequence::MODULE_TABLES as $class => $table) {
            DB::table($table)->where('asset_tag', 'like', '__-%-__-%')->orderBy('id')->select('id', 'asset_tag')
                ->chunkById(500, function ($rows) use ($class): void {
                    foreach ($rows as $row) {
                        $parts = AssetTagSequence::parse($row->asset_tag);
                        if ($parts === null || $parts['scope'] === '') {
                            continue;
                        }

                        DB::table('asset_tag_sequences')->insertOrIgnore([
                            'scope' => $parts['scope'],
                            'sequence' => $parts['sequence'],
                            'item_type' => $class,
                            'item_id' => $row->id,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                });
        }
    }

    public function down(): void
    {
        DB::table('asset_tag_sequences')->where('scope', '!=', '')->delete();

        Schema::table('asset_tag_sequences', function (Blueprint $table): void {
            $table->dropUnique(['scope', 'sequence']);
            $table->unique('sequence');
        });
        Schema::table('asset_tag_sequences', function (Blueprint $table): void {
            $table->dropColumn('scope');
        });
        Schema::table('settings', function (Blueprint $table): void {
            $table->dropColumn('asset_tag_format');
        });

        Schema::dropIfExists('asset_tag_aliases');
        Schema::dropIfExists('asset_tag_sites');
        Schema::dropIfExists('asset_tag_states');
    }
};
