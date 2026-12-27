<?php

namespace App\Enums;

enum DatabaseBackupStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';

    /**
     * @return list<self>
     */
    public static function active(): array
    {
        return [self::Pending, self::Running];
    }
}
