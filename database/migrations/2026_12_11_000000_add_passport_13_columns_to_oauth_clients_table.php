<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Passport 13 (Build 2 M5): add the new oauth_clients columns without dropping the old ones.
 *
 * Once redirect_uris / grant_types exist, Passport's ClientRepository stops writing
 * the legacy redirect / personal_access_client / password_client columns, so those
 * are relaxed (nullable / default false) to keep `passport:client` working.
 * Existing rows keep NULL in the new columns, so Client falls back to the legacy flags.
 */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return $this->connection ?? config('passport.connection');
    }

    public function up(): void
    {
        Schema::table('oauth_clients', function (Blueprint $table) {
            if (! Schema::hasColumn('oauth_clients', 'owner_type')) {
                $table->nullableMorphs('owner');
            }
            if (! Schema::hasColumn('oauth_clients', 'redirect_uris')) {
                $table->text('redirect_uris')->nullable();
            }
            if (! Schema::hasColumn('oauth_clients', 'grant_types')) {
                $table->text('grant_types')->nullable();
            }
        });

        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->text('redirect')->nullable()->change();
            $table->boolean('personal_access_client')->default(false)->change();
            $table->boolean('password_client')->default(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->dropMorphs('owner');
            $table->dropColumn(['redirect_uris', 'grant_types']);
        });
    }
};
