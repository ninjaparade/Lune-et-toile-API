<?php

namespace App\Console\Commands;

use App\Models\DatabaseBackup;
use Illuminate\Console\Command;

/**
 * Requests a database backup by hand, like the Backups page's button does. database:run-backups runs it.
 */
class BackupDatabase extends Command
{
    protected $signature = 'database:backup {--requested-by=Command line : Shown as who asked for the backup}';

    protected $description = 'Request a database backup (run by database:run-backups)';

    public function handle(): int
    {
        if (! DatabaseBackup::request(requestedBy: $this->option('requested-by'))) {
            $this->components->warn('A backup is already pending or running.');

            return self::SUCCESS;
        }

        $this->components->info('Backup requested. database:run-backups will start it within a minute.');

        return self::SUCCESS;
    }
}
