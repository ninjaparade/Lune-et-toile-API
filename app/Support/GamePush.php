<?php

namespace App\Support;

use App\Models\Game;
use App\Models\User;
use App\Services\Apns;

use function Illuminate\Support\defer;

/**
 * The notifications a game sends. Deliberately generic — no names or move details on the
 * lock screen. Sent after the response so a slow APNs round trip never holds up a move.
 */
class GamePush
{
    public static function invited(Game $game): void
    {
        self::send($game->invited, "You've been invited to a new game.", $game);
    }

    public static function accepted(Game $game, User $by): void
    {
        $creator = $game->white_id === $by->id ? $game->black : $game->white;
        $body = $game->white_id === $creator?->id ? "Your game was accepted — it's your move." : 'Your game was accepted.';
        self::send($creator, $body, $game);
    }

    public static function declined(Game $game): void
    {
        self::send(User::find($game->created_by), 'Your game invitation was declined.', $game);
    }

    public static function moved(Game $game, User $by): void
    {
        if ($game->isCribbage()) {
            self::cribbage($game, $by);

            return;
        }
        $body = match (true) {
            $game->status !== Game::FINISHED => "It's your move.",
            $game->result === '1/2-1/2' => 'The game ended in a draw.',
            default => 'Checkmate — you lost this one.',
        };
        self::send(self::opponentOf($game, $by), $body, $game);
    }

    public static function resigned(Game $game, User $by): void
    {
        self::send(self::opponentOf($game, $by), 'Your opponent resigned — you won!', $game);
    }

    public static function nudged(Game $game, User $by): void
    {
        self::send(self::opponentOf($game, $by), "Friendly nudge — it's your move.", $game);
    }

    public static function messaged(Game $game, User $by): void
    {
        self::send(self::opponentOf($game, $by), 'You have a new message.', $game);
    }

    /** Only tell the opponent when it has become their turn (or the game ended). */
    private static function cribbage(Game $game, User $by): void
    {
        $opponent = self::opponentOf($game, $by);
        if ($game->status === Game::FINISHED) {
            self::send($opponent, 'Game over — you lost this one.', $game);
        } elseif ($opponent && in_array($opponent->id, $game->playerIdsToAct(), true)) {
            self::send($opponent, "It's your turn.", $game);
        }
    }

    private static function opponentOf(Game $game, User $player): ?User
    {
        return $game->white_id === $player->id ? $game->black : $game->white;
    }

    private static function send(?User $to, string $body, Game $game): void
    {
        if (! $to) {
            return;
        }

        defer(fn () => app(Apns::class)->send($to, $body, ['game' => $game->uid], $game->type));
    }
}
