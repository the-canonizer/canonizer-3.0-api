<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Port of UI-UX-Overhaul (#1417/#1418). credential_id can be up to 1023 raw bytes, so it is
 * stored whole as TEXT; uniqueness and lookups use credential_id_hash (SHA-256 hex).
 * user_id takes the same integer type as person.id (INT UNSIGNED in production, BIGINT in
 * some environments) so the foreign key can be created; it cascades on delete.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_passkeys')) {
            return;
        }
        $personIdIsBig = str_contains(strtolower((string) Schema::getColumnType('person', 'id', true)), 'bigint');
        Schema::create('user_passkeys', function (Blueprint $table) use ($personIdIsBig) {
            $table->bigIncrements('id');
            $personIdIsBig ? $table->unsignedBigInteger('user_id') : $table->unsignedInteger('user_id');
            $table->text('credential_id'); // base64url
            $table->char('credential_id_hash', 64)->unique();
            $table->text('public_key'); // PEM
            $table->unsignedBigInteger('sign_count')->default(0);
            $table->string('transports')->nullable(); // JSON array
            $table->string('aaguid', 64)->nullable(); // hex
            $table->string('label')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('person')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_passkeys');
    }
};
