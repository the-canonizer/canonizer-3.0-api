<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ported from canonizer-service (master 73e3b4a, 2022_12_26_101337_create_command_histories_table).
 * Guarded with hasTable: databases shared with the old service already have this table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('command_histories')) {
            return;
        }

        Schema::create('command_histories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable()->comment('Name of command');
            $table->json('parameters')->nullable()->comment('Parameters given to command at calling.');
            $table->longText('error_output')->nullable()->comment('Error of command failure in case of any.');
            $table->integer('started_at')->default(0)->comment('Start Time of Command');
            $table->integer('finished_at')->default(0)->comment('End Time of Command');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('command_histories');
    }
};
