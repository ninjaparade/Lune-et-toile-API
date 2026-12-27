<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per database backup. A backup is requested as pending (by the Backups page or database:backup),
     * then database:run-backups dumps the database, uploads it to R2 and records where it landed.
     */
    public function up(): void
    {
        Schema::create('database_backups', function (Blueprint $table) {
            $table->id();
            $table->string('status');
            $table->foreignId('requested_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('requested_by')->nullable();
            $table->string('object_key')->nullable();
            $table->string('filename')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        // At most one backup may be pending or running at a time.
        DB::statement("create unique index database_backups_one_active on database_backups ((true)) where status in ('pending', 'running')");
    }

    public function down(): void
    {
        Schema::dropIfExists('database_backups');
    }
};
