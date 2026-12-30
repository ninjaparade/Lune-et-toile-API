<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Declined cribbage invitations used to stay behind as games nobody can join (the app can't invite
     * someone else into one), listed for their creator as if still waiting on a reply. Declining now
     * deletes them; this clears the ones left from before.
     */
    public function up(): void
    {
        DB::table('games')
            ->where('type', 'cribbage')
            ->where('status', 'waiting')
            ->whereNull('invited_id')
            ->delete();
    }

    /**
     * The games are gone for good (nothing was played in them).
     */
    public function down(): void
    {
        //
    }
};
