<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            // chess | cribbage. Existing games (and the chess app, which never sends a type) stay chess.
            $table->string('type', 16)->default('chess')->after('uid')->index();
            // Cribbage only: deck, hands, crib and scores. Never sent whole — see Cribbage::view().
            $table->json('state')->nullable()->after('moves');
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn(['type', 'state']);
        });
    }
};
