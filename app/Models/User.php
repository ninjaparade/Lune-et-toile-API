<?php

namespace App\Models;

use App\Events\GameUpdated;
use App\Support\Cribbage\Cribbage;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'username', 'email', 'password'])]
#[Hidden(['password'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUlids, Notifiable, SoftDeletes;

    /**
     * The shareable ULID goes in `uid`; the integer `id` stays the primary key.
     *
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['uid'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'apps' => 'array',
            'password' => 'hashed',
            'ad_free' => 'boolean',
            'chat_enabled' => 'boolean',
            'is_demo' => 'boolean',
            'is_admin' => 'boolean',
            'preferences' => 'array',
        ];
    }

    /**
     * Saved gameplay preferences over the defaults.
     *
     * @return array{undo_seconds: int, piece_set: string}
     */
    public function gamePreferences(): array
    {
        return array_merge(config('etoile.preferences.defaults'), $this->preferences ?? []);
    }

    public function showsAds(): bool
    {
        return config('etoile.ads_enabled') && ! $this->ad_free;
    }

    public function friends(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'friendships', 'user_id', 'friend_id')->withTimestamps();
    }

    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    /**
     * Games waiting on this player — their move or an invitation. Used as the app badge.
     */
    public function pendingCount(string $type = Game::CHESS): int
    {
        $invites = Game::ofType($type)->where('status', Game::WAITING)->where('invited_id', $this->id)->count();
        $turns = Game::ofType($type)->involving($this)->where('status', Game::ACTIVE)->get()
            ->filter(fn (Game $game) => in_array($this->id, $game->playerIdsToAct(), true))
            ->count();

        return $invites + $turns;
    }

    /**
     * Remove the player and everything personal to them. The row stays (soft deleted, as
     * "Deleted player") so opponents keep their games; games in progress end as a resignation.
     */
    public function deleteAccount(): void
    {
        Game::involving($this)->get()->each(function (Game $game) {
            if ($game->status === Game::WAITING) {
                GameUpdated::send($game);
                $game->delete();

                return;
            }
            if ($game->status === Game::ACTIVE) {
                $game->forceFill(['status' => Game::FINISHED, 'termination' => 'resignation',
                    'result' => $game->white_id === $this->id ? '0-1' : '1-0']);
            }
            $game->save();
            GameUpdated::send($game->load(['white', 'black', 'invited']));
        });

        $this->tokens()->delete();
        $this->deviceTokens()->delete();
        $this->friends()->detach();
        DB::table('friendships')->where('friend_id', $this->id)->delete();
        Invitation::where('inviter_id', $this->id)->delete();

        // Keep the username (reserved, shown on old games); drop everything else personal.
        $this->forceFill([
            'name' => 'Deleted player',
            'email' => "deleted-{$this->uid}@deleted.invalid",
            'password' => Str::random(64),
            'chat_enabled' => false,
        ])->save();
        $this->delete();
    }

    /** Players this player has blocked. */
    public function blocked(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'blocks', 'blocker_id', 'blocked_id')->withTimestamps();
    }

    /** True if either player has blocked the other. */
    public function hasBlockWith(User $other): bool
    {
        return DB::table('blocks')
            ->where(fn ($q) => $q->where('blocker_id', $this->id)->where('blocked_id', $other->id))
            ->orWhere(fn ($q) => $q->where('blocker_id', $other->id)->where('blocked_id', $this->id))
            ->exists();
    }

    /**
     * Block another player: unfriend both ways, end games between you (no result) and
     * cancel pending invitations. They aren't told.
     */
    public function block(User $other): void
    {
        $this->blocked()->syncWithoutDetaching([$other->id]);
        $this->unfriend($other);

        Game::involving($this)->where('status', '!=', Game::FINISHED)->get()
            ->filter(fn (Game $game) => in_array($other->id, [$game->white_id, $game->black_id, $game->invited_id], true))
            ->each(function (Game $game) {
                if ($game->status === Game::WAITING) {
                    GameUpdated::send($game);
                    $game->delete();

                    return;
                }
                $game->update(['status' => Game::FINISHED, 'result' => '*', 'termination' => 'blocked']);
                GameUpdated::send($game->load(['white', 'black', 'invited']));
            });
    }

    public function befriend(User $other): void
    {
        $this->friends()->syncWithoutDetaching([$other->id]);
        $other->friends()->syncWithoutDetaching([$this->id]);
    }

    public function unfriend(User $other): void
    {
        $this->friends()->detach($other->id);
        $other->friends()->detach($this->id);
    }

    public function isFriendsWith(User $other): bool
    {
        return $this->friends()->whereKey($other->id)->exists();
    }

    /**
     * Turn email invitations sent to this user's address into friendships.
     */
    public function acceptInvitations(): void
    {
        Invitation::where('email', $this->email)->with('inviter')->get()
            ->each(function (Invitation $invitation) {
                $this->befriend($invitation->inviter);
                $invitation->delete();
            });
    }

    /** Whether they've signed in to this game's app. */
    public function hasApp(string $type): bool
    {
        return in_array($type, $this->apps ?? [], true);
    }

    /**
     * Averages across every cribbage game this player has played (hands are counted as
     * they finish, so games in progress count too).
     *
     * @return array{hands: int, average_hand: float, average_crib: float, average_pegging: float, best_hand: int}
     */
    public function cribbageStats(): array
    {
        $totals = Cribbage::NO_STATS;
        Game::ofType(Game::CRIBBAGE)
            ->where(fn (Builder $q) => $q->where('white_id', $this->id)->orWhere('black_id', $this->id))
            ->whereNotNull('state')
            ->get(['white_id', 'black_id', 'state'])
            ->each(function (Game $game) use (&$totals) {
                $stats = $game->state['stats'][$game->seatOf($this)] ?? null;
                if (! $stats) {
                    return;
                }
                foreach ($stats as $key => $value) {
                    $totals[$key] = $key === 'best_hand' ? max($totals[$key], $value) : $totals[$key] + $value;
                }
            });

        $average = fn (int $points, int $count) => $count ? round($points / $count, 1) : 0.0;

        return [
            'hands' => $totals['hands'],
            'average_hand' => $average($totals['hand_points'], $totals['hands']),
            'average_crib' => $average($totals['crib_points'], $totals['cribs']),
            'average_pegging' => $average($totals['pegging_points'], $totals['hands']),
            'best_hand' => $totals['best_hand'],
        ];
    }

    /**
     * Finished games this user played, optionally only those against `$opponent`.
     */
    public function finishedGames(?User $opponent = null, string $type = Game::CHESS): Builder
    {
        return Game::ofType($type)
            ->where('status', Game::FINISHED)
            ->where('result', '!=', '*')
            ->where(fn (Builder $q) => $q->where('white_id', $this->id)->orWhere('black_id', $this->id))
            ->when($opponent, fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('white_id', $opponent->id)->orWhere('black_id', $opponent->id)));
    }

    /**
     * Win/loss/draw counts, computed from finished games.
     *
     * @return array{wins: int, losses: int, draws: int}
     */
    public function record(?User $opponent = null, string $type = Game::CHESS): array
    {
        $record = ['wins' => 0, 'losses' => 0, 'draws' => 0];

        foreach ($this->finishedGames($opponent, $type)->get(['white_id', 'black_id', 'result']) as $game) {
            $won = ($game->white_id === $this->id && $game->result === '1-0')
                || ($game->black_id === $this->id && $game->result === '0-1');
            $key = match (true) {
                $game->result === '1/2-1/2' => 'draws',
                $won => 'wins',
                default => 'losses',
            };
            $record[$key]++;
        }

        return $record;
    }
}
