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
            'banned_at' => 'datetime',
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
        $this->leaveEverything();

        // Keep the username (reserved, shown on old games); drop everything else personal.
        $this->forceFill([
            'name' => 'Deleted player',
            'email' => "deleted-{$this->uid}@deleted.invalid",
            'password' => Str::random(64),
            'chat_enabled' => false,
        ])->save();
        $this->delete();
    }

    public function isBanned(): bool
    {
        return $this->banned_at !== null;
    }

    /**
     * Shut the player out for good, keeping the row so the email and username can't sign up again.
     * Lifting the ban lets them sign in again (friendships aren't restored; ended games stay ended).
     */
    public function ban(?string $reason = null): void
    {
        $this->leaveEverything();
        $this->forceFill(['banned_at' => now(), 'ban_reason' => $reason])->save();
    }

    public function unban(): void
    {
        $this->forceFill(['banned_at' => null, 'ban_reason' => null])->save();
    }

    /**
     * Leaving for good (deleted or banned): unfinished games end as a resignation (unjoined ones
     * are deleted), every session and push token is revoked, and friendships and email invitations
     * go. Broadcasts go out after the response, so they load the players then.
     */
    private function leaveEverything(): void
    {
        Game::involving($this)->where('status', '!=', Game::FINISHED)->get()->each(function (Game $game) {
            if ($game->status === Game::WAITING) {
                GameUpdated::send($game, deleted: true);
                $game->delete();

                return;
            }
            $game->forceFill(['status' => Game::FINISHED, 'termination' => 'resignation',
                'result' => $game->white_id === $this->id ? '0-1' : '1-0'])->save();
            GameUpdated::send($game);
        });

        $this->tokens()->delete();
        $this->deviceTokens()->delete();
        $this->friends()->detach();
        DB::table('friendships')->where('friend_id', $this->id)->delete();
        Invitation::where('inviter_id', $this->id)->delete();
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
                    GameUpdated::send($game, deleted: true);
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
        // Only the stats out of each game's state, not the whole thing.
        Game::ofType(Game::CRIBBAGE)
            ->where(fn (Builder $q) => $q->where('white_id', $this->id)->orWhere('black_id', $this->id))
            ->whereNotNull('state')
            ->toBase()
            ->get(['white_id', 'black_id', 'state->stats as stats'])
            ->each(function (object $game) use (&$totals) {
                $seat = (int) $game->white_id === $this->id ? 'white' : 'black';
                $stats = json_decode($game->stats ?? 'null', true)[$seat] ?? null;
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
        $counts = $this->finishedGames($opponent, $type)->toBase()->selectRaw(
            "count(*) as total,
            sum(case when result = '1/2-1/2' then 1 else 0 end) as draws,
            sum(case when (white_id = ? and result = '1-0') or (black_id = ? and result = '0-1') then 1 else 0 end) as wins",
            [$this->id, $this->id],
        )->first();

        $wins = (int) $counts->wins;
        $draws = (int) $counts->draws;

        return ['wins' => $wins, 'losses' => (int) $counts->total - $wins - $draws, 'draws' => $draws];
    }
}
