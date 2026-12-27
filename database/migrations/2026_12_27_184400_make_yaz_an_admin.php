<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Yaz can sign in to /admin. Does nothing where that account doesn't exist. */
    public function up(): void
    {
        DB::table('users')->where('email', 'yazjallad@gmail.com')->update(['is_admin' => true]);
    }

    public function down(): void
    {
        DB::table('users')->where('email', 'yazjallad@gmail.com')->update(['is_admin' => false]);
    }
};
