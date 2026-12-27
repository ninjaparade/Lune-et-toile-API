<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DatabaseBackupStatus;
use App\Models\DatabaseBackup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Database backups for super admins: request one, follow it, download it from R2 through a short-lived link, delete it.
 */
class DatabaseBackupController
{
    public function index(): Response
    {
        $backups = DatabaseBackup::query()->latest('id')->paginate(25)->through(fn (DatabaseBackup $backup) => [
            'id' => $backup->id,
            'status' => $backup->status->value,
            'filename' => $backup->filename,
            'requested_by' => $backup->requested_by,
            'size_bytes' => $backup->size_bytes,
            'error' => $backup->error,
            'created_at' => $backup->created_at->toIso8601String(),
            'completed_at' => $backup->completed_at?->toIso8601String(),
        ]);

        return Inertia::render('Backups', [
            'backups' => $backups,
            'inProgress' => DatabaseBackup::isInProgress(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (! DatabaseBackup::request($request->user())) {
            return back()->with('error', 'A backup is already pending or running.');
        }

        return back()->with('success', 'Backup requested. It starts within a minute.');
    }

    public function download(DatabaseBackup $backup): RedirectResponse
    {
        abort_unless($backup->status === DatabaseBackupStatus::Completed && $backup->object_key, 404);

        $url = Storage::disk('r2')->temporaryUrl($backup->object_key, now()->addMinutes(5), [
            'ResponseContentDisposition' => 'attachment; filename="'.$backup->filename.'"',
        ]);

        return redirect()->away($url);
    }

    /**
     * Deletes the backup and its file in R2. A pending or running backup can't be deleted, since it would still upload afterwards.
     */
    public function destroy(DatabaseBackup $backup): RedirectResponse
    {
        if ($backup->isActive()) {
            return back()->with('error', 'A backup can\'t be deleted while it is pending or running.');
        }

        if ($backup->object_key) {
            try {
                Storage::disk('r2')->delete($backup->object_key);
            } catch (Throwable $exception) {
                report($exception);

                return back()->with('error', 'Could not delete the file from R2, so the backup was kept. Try again.');
            }
        }

        $backup->delete();

        return back()->with('success', 'Backup deleted.');
    }
}
