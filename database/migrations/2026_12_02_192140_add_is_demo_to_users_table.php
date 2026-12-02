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
            // App Review and its fake opponents (DemoSeeder): can't be deleted, friended or invite anyone.
            $table->boolean('is_demo')->default(false)->after('chat_enabled');
        });

        // Usernames are unique regardless of case ("Yaz" and "yaz" are the same player).
        DB::table('users')->update(['username' => DB::raw('lower(username)')]);
        DB::statement('create unique index users_username_lower_unique on users (lower(username))');
    }

    public function down(): void
    {
        DB::statement('drop index if exists users_username_lower_unique');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_demo');
        });
    }
};
