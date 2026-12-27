<?php

namespace Database\Factories;

use App\Enums\DatabaseBackupStatus;
use App\Models\DatabaseBackup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DatabaseBackup>
 */
class DatabaseBackupFactory extends Factory
{
    /**
     * A finished backup.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $filename = 'etoile_'.fake()->unique()->numerify('2026####_######').'.sql.gz';

        return [
            'status' => DatabaseBackupStatus::Completed,
            'requested_by' => fake()->name(),
            'object_key' => DatabaseBackup::R2_PREFIX.'/'.$filename,
            'filename' => $filename,
            'size_bytes' => fake()->numberBetween(1_000, 10_000_000),
            'started_at' => now()->subMinutes(2),
            'completed_at' => now()->subMinute(),
        ];
    }

    public function pending(): static
    {
        return $this->state(['status' => DatabaseBackupStatus::Pending, 'object_key' => null, 'filename' => null, 'size_bytes' => null, 'started_at' => null, 'completed_at' => null]);
    }

    public function running(): static
    {
        return $this->state(['status' => DatabaseBackupStatus::Running, 'size_bytes' => null, 'started_at' => now(), 'completed_at' => null]);
    }

    public function failed(): static
    {
        return $this->state(['status' => DatabaseBackupStatus::Failed, 'size_bytes' => null, 'error' => 'pg_dump: connection refused']);
    }
}
