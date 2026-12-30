<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two things went wrong on installations that use DB_CONNECTION=mariadb:
 *
 * - The move of the API clients to UUIDs did nothing, but was recorded as
 *   done, so no API client can be created there. This runs it where the old
 *   numeric ids are still in place.
 * - The column with the person who approved a client is a native UUID, which
 *   turns a user id into NULL. It becomes text, as with DB_CONNECTION=mysql.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getColumnType('oauth_clients', 'id') === 'bigint') {
            (require database_path('migrations/2026_11_10_164924_migrate_oauth_clients_to_uuid_primary_keys.php'))->up();
        }

        if (Schema::getColumnType('oauth_clients', 'approved_by_id') === 'uuid') {
            Schema::table('oauth_clients', function (Blueprint $table) {
                $table->char('approved_by_id', 36)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        // The original migration goes back to numeric ids.
    }
};
