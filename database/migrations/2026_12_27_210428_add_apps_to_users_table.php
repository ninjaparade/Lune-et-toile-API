<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which of the games' apps each player has signed in to. Everyone so far came from chess.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('apps')->nullable();
        });

        DB::table('users')->update(['apps' => json_encode(['chess'])]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('apps');
        });
    }
};
