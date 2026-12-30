<?php

namespace App\Models;

use App\Support\Cribbage\Cribbage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

#[Fillable(['type', 'state', 'created_by', 'white_id', 'black_id', 'invited_id', 'status', 'moves', 'result', 'termination'])]
class Game extends Model
{
    use HasUlids;

    public const WAITING = 'waiting';

    public const ACTIVE = 'active';

    public const FINISHED = 'finished';

    public const CHESS = 'chess';

    public const CRIBBAGE = 'cribbage';

    public const TYPES = [self::CHESS, self::CRIBBAGE];

    protected $attributes = [
        'type' => self::CHESS,
        'status' => self::WAITING,
        'moves' => '[]',
    ];

    protected function casts(): array
    {
        return ['moves' => 'array', 'state' => 'array', 'white_nudged_at' => 'datetime', 'black_nudged_at' => 'datetime'];
    }

    /**
     * The ULID goes in `uid`; the integer `id` stays the primary key.
     *
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['uid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uid';
    }

    public function white(): BelongsTo
    {
        return $this->belongsTo(User::class, 'white_id')->withTrashed();
    }

    public function black(): BelongsTo
    {
        return $this->belongsTo(User::class, 'black_id')->withTrashed();
    }

    public function invited(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_id')->withTrashed();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * Games the user plays in or has been invited to.
     */
    public function scopeInvolving(Builder $query, User $user): void
    {
        $query->where(fn (Builder $q) => $q
            ->where('white_id', $user->id)
            ->orWhere('black_id', $user->id)
            ->orWhere('invited_id', $user->id));
    }

    /**
     * Games of one kind. Each app only ever sees its own.
     */
    public function scopeOfType(Builder $query, string $type): void
    {
        $query->where('type', $type);
    }

    /**
     * The game type an app asked for (`?type=`, a `type` field, or else the app's X-Etoile-App
     * header). The chess app sends none of these.
     */
    public static function typeFrom(Request $request): string
    {
        $type = $request->input('type') ?? $request->header('X-Etoile-App');

        return in_array($type, self::TYPES, true) ? $type : self::CHESS;
    }

    public function isCribbage(): bool
    {
        return $this->type === self::CRIBBAGE;
    }

    /** "white" or "black" — cribbage reuses the chess seats. */
    public function seatOf(User $user): ?string
    {
        return match ($user->id) {
            $this->white_id => 'white',
            $this->black_id => 'black',
            default => null,
        };
    }

    /**
     * Players who have something to do right now (both, while cribbage players discard).
     *
     * @return list<int>
     */
    public function playerIdsToAct(): array
    {
        if ($this->status !== self::ACTIVE) {
            return [];
        }
        if (! $this->isCribbage()) {
            return [$this->playerToMoveId()];
        }

        return array_map(fn (string $seat) => $this->{"{$seat}_id"}, Cribbage::waitingOn($this->state));
    }

    public function isPlayer(User $user): bool
    {
        return in_array($user->id, [$this->white_id, $this->black_id], true);
    }

    public function canBeSeenBy(User $user): bool
    {
        return $this->isPlayer($user) || $this->invited_id === $user->id;
    }

    /**
     * When the given side may nudge next (null = now).
     */
    public function nextNudgeAt(string $color): ?Carbon
    {
        $next = $this->{"{$color}_nudged_at"}?->copy()->addMinutes(config('etoile.nudge_cooldown_minutes'));

        return $next?->isFuture() ? $next : null;
    }

    /**
     * Chess: whose turn it is by ply count (even = white, odd = black).
     */
    public function playerToMoveId(): ?int
    {
        return count($this->moves) % 2 === 0 ? $this->white_id : $this->black_id;
    }

    /**
     * Which seats count their own cribbage hands: each player's own account setting.
     *
     * @return array{white: bool, black: bool}
     */
    public function countingBySeat(): array
    {
        return [
            'white' => (bool) ($this->white?->gamePreferences()['count_by_hand'] ?? false),
            'black' => (bool) ($this->black?->gamePreferences()['count_by_hand'] ?? false),
        ];
    }

    /** Chat is opt-in: only when both players have had it switched on. */
    public function chatEnabled(): bool
    {
        return (bool) ($this->white?->chat_enabled && $this->black?->chat_enabled);
    }
}
