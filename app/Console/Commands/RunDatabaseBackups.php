<?php

namespace App\Console\Commands;

use App\Enums\DatabaseBackupStatus;
use App\Models\DatabaseBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Runs the pending backup, if any: database/backup-postgres.sh dumps the database,
 * the dump is uploaded to R2, and the row records the result.
 */
class RunDatabaseBackups extends Command
{
    /** How long the dump may run before it is killed. */
    public const TIMEOUT_MINUTES = 60;

    /** A backup still marked running after this long died without recording why, such as on a deploy or reboot. */
    private const STALE_AFTER_MINUTES = self::TIMEOUT_MINUTES + 30;

    protected $signature = 'database:run-backups';

    protected $description = 'Run the pending database backup and upload it to R2';

    public function handle(): int
    {
        $this->failStaleBackups();

        $backup = DatabaseBackup::query()->where('status', DatabaseBackupStatus::Pending)->oldest('id')->first();

        if (! $backup) {
            return self::SUCCESS;
        }

        // The random suffix keeps the key unguessable, since the bucket also serves public files.
        $filename = config('database.connections.'.config('database.default').'.database')
            .'_'.now()->format('Ymd_His').'_'.Str::lower(Str::random(12)).'.sql.gz';
        $localPath = storage_path('app/backups/'.$filename);

        $backup->update([
            'status' => DatabaseBackupStatus::Running,
            'object_key' => DatabaseBackup::R2_PREFIX.'/'.$filename,
            'filename' => $filename,
            'started_at' => now(),
        ]);

        try {
            File::ensureDirectoryExists(dirname($localPath));

            $result = Process::path(base_path())
                ->timeout(self::TIMEOUT_MINUTES * 60)
                ->run(['bash', 'database/backup-postgres.sh', '--output', $localPath]);

            if ($result->failed()) {
                return $this->recordFailure($backup, trim($result->errorOutput()."\n".$result->output()));
            }

            $this->upload($localPath, $backup->object_key);
        } catch (Throwable $exception) {
            return $this->recordFailure($backup, $exception->getMessage());
        } finally {
            if (is_file($localPath)) {
                unlink($localPath);
            }
        }

        $backup->update([
            'status' => DatabaseBackupStatus::Completed,
            'size_bytes' => $this->uploadedSize($backup->object_key),
            'completed_at' => now(),
        ]);

        $this->components->info("Backup uploaded: {$backup->object_key}");

        return self::SUCCESS;
    }

    private function upload(string $localPath, string $objectKey): void
    {
        $stream = fopen($localPath, 'r');

        if ($stream === false) {
            throw new RuntimeException("Could not open the dump at {$localPath}.");
        }

        try {
            $uploaded = Storage::disk('r2')->writeStream($objectKey, $stream, [
                'visibility' => 'private',
                'ContentType' => 'application/gzip',
            ]);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if (! $uploaded) {
            throw new RuntimeException('Uploading the dump to R2 failed.');
        }
    }

    private function recordFailure(DatabaseBackup $backup, string $error): int
    {
        $backup->update([
            'status' => DatabaseBackupStatus::Failed,
            'error' => Str::limit($error, 4000),
            'completed_at' => now(),
        ]);

        $this->components->error("Backup failed: {$backup->filename}");

        return self::FAILURE;
    }

    private function failStaleBackups(): void
    {
        DatabaseBackup::query()
            ->where('status', DatabaseBackupStatus::Running)
            ->where('started_at', '<', now()->subMinutes(self::STALE_AFTER_MINUTES))
            ->update([
                'status' => DatabaseBackupStatus::Failed,
                'error' => 'Stopped without finishing, likely from a deploy or server restart.',
                'completed_at' => now(),
            ]);
    }

    private function uploadedSize(string $objectKey): ?int
    {
        try {
            return Storage::disk('r2')->size($objectKey);
        } catch (Throwable) {
            return null;
        }
    }
}
