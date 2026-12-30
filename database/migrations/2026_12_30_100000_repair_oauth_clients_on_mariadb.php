<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Leaves the API clients the same way on every installation:
 *
 * - With DB_CONNECTION=mariadb the move of the API clients to UUIDs did
 *   nothing, but was recorded as done, so no API client can be created. This runs it where the old
 *   numeric ids are still in place.
 * - The column with the person who approved a client is a native UUID, which
 *   turns a user id into NULL. It becomes text, as with DB_CONNECTION=mysql.
 * - The Docker image used to create the table with Passport's own columns
 *   instead of the ones this application reads, so the OAuth settings page
 *   failed on new installations. The clients keep their id and secret.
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

        if (Schema::hasColumn('oauth_clients', 'grant_types')) {
            $this->useApplicationColumns();
        }
    }

    private function useApplicationColumns(): void
    {
        // A previous attempt may have stopped halfway: this can run again.
        if (! Schema::hasColumn('oauth_clients', 'personal_access_client')) {
            Schema::table('oauth_clients', function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->nullable()->index()->after('id');
                $table->text('redirect')->nullable()->after('provider');
                $table->boolean('personal_access_client')->default(false)->after('redirect');
                $table->boolean('password_client')->default(false)->after('personal_access_client');
            });
        }

        foreach (DB::table('oauth_clients')->get() as $client) {
            $grants = (array) json_decode((string) $client->grant_types, true);

            DB::table('oauth_clients')->where('id', $client->id)->update([
                'user_id' => $client->owner_id,
                'redirect' => implode(',', (array) json_decode((string) $client->redirect_uris, true)),
                'personal_access_client' => in_array('personal_access', $grants, true),
                'password_client' => in_array('password', $grants, true),
            ]);
        }

        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->text('redirect')->nullable(false)->change();
            $table->dropMorphs('owner');
            $table->dropColumn(['redirect_uris', 'grant_types']);
        });
    }

    public function down(): void
    {
        // The original migration goes back to numeric ids.
    }
};
