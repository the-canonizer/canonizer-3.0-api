<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Same filename as origin/UI-UX-Overhaul; guarded so a later merge of that branch is a no-op.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('person', 'parent_user_id')) {
            return;
        }
        Schema::table('person', function (Blueprint $table) {
            $table->unsignedInteger('parent_user_id')->nullable()->default(null)->after('id');
            $table->index('parent_user_id');
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('person', 'parent_user_id')) {
            return;
        }
        Schema::table('person', function (Blueprint $table) {
            $table->dropIndex(['parent_user_id']);
            $table->dropColumn('parent_user_id');
        });
    }
};
