<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['reporter_id', 'reported_id', 'game_id', 'reason', 'details', 'reported_username', 'messages'])]
class Report extends Model
{
    public const REASONS = ['harassment', 'inappropriate_name', 'inappropriate_messages', 'cheating', 'other'];

    protected function casts(): array
    {
        return ['messages' => 'array'];
    }
}
