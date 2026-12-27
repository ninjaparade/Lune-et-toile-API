<?php

namespace App\Models;

use App\Enums\DatabaseBackupStatus;
use Database\Factories\DatabaseBackupFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * A gzipped dump of the app database, uploaded to the R2 bucket at object_key.
 * A unique index allows only one pending or running backup at a time.
 */
class DatabaseBackup extends Model
{
    /** @use HasFactory<DatabaseBackupFactory> */
    use HasFactory;

    /** Where in the R2 bucket the dumps are kept. */
    public const R2_PREFIX = 'db-backups';

    protected $fillable = ['status', 'requested_by_id', 'requested_by', 'object_key', 'filename', 'size_bytes', 'error', 'started_at', 'completed_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DatabaseBackupStatus::class,
            'size_bytes' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * Queue a backup for database:run-backups, or return null when one is already pending or running.
     */
    public static function request(?User $user = null, ?string $requestedBy = null): ?self
    {
        try {
            // The transaction gives the insert its own savepoint, so a rejected insert doesn't abort an outer transaction.
            return DB::transaction(fn () => self::create([
                'status' => DatabaseBackupStatus::Pending,
                'requested_by_id' => $user?->id,
                'requested_by' => $requestedBy ?? $user?->username,
            ]));
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    public static function isInProgress(): bool
    {
        return self::query()->active()->exists();
    }

    public function isActive(): bool
    {
        return in_array($this->status, DatabaseBackupStatus::active(), true);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', DatabaseBackupStatus::active());
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }
}
