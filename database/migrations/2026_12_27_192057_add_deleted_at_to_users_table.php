<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Deleted accounts stay as an anonymous row so opponents keep their games.
            $table->softDeletes();
            $table->dropUnique('users_username_unique');
        });

        // A deleted player's username is free again, so uniqueness only covers live accounts.
        DB::statement('drop index if exists users_username_lower_unique');
        DB::statement('create unique index users_username_lower_unique on users (lower(username)) where deleted_at is null');
    }

    public function down(): void
    {
        DB::statement('drop index if exists users_username_lower_unique');
        DB::statement('create unique index users_username_lower_unique on users (lower(username))');

        Schema::table('users', function (Blueprint $table) {
            $table->unique('username');
            $table->dropSoftDeletes();
        });
    }
};
