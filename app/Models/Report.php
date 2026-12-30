<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['reporter_id', 'reported_id', 'game_id', 'reason', 'details', 'reported_username', 'messages'])]
class Report extends Model
{
    public const REASONS = ['harassment', 'inappropriate_name', 'inappropriate_messages', 'cheating', 'other'];

    protected function casts(): array
    {
        return ['messages' => 'array', 'resolved_at' => 'datetime'];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id')->withTrashed();
    }

    public function reported(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_id')->withTrashed();
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }
}
