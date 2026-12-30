<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the lookups every request makes: a player's games (polls, badges, profiles),
 * a game's chat, a player's devices (every push) and a username (profile links, friends).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->index(['white_id', 'type', 'status']);
            $table->index(['black_id', 'type', 'status']);
            $table->index(['invited_id', 'type', 'status']);
            // Only two values, and every query by type now also names a player.
            $table->dropIndex(['type']);
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->index(['game_id', 'id']);
        });

        Schema::table('device_tokens', function (Blueprint $table) {
            $table->index(['user_id', 'app']);
        });

        // Usernames are stored lowercase; the unique index is on lower(username), which `username = ?` can't use.
        DB::statement('create index users_username_live_index on users (username) where deleted_at is null');
    }

    public function down(): void
    {
        DB::statement('drop index if exists users_username_live_index');

        Schema::table('device_tokens', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'app']);
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex(['game_id', 'id']);
        });

        Schema::table('games', function (Blueprint $table) {
            $table->index('type');
            $table->dropIndex(['invited_id', 'type', 'status']);
            $table->dropIndex(['black_id', 'type', 'status']);
            $table->dropIndex(['white_id', 'type', 'status']);
        });
    }
};
