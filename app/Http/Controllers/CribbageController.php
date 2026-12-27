<?php

namespace App\Http\Controllers;

use App\Events\GameUpdated;
use App\Http\Resources\GameResource;
use App\Models\Game;
use App\Support\Cribbage\Cribbage;
use App\Support\GamePush;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Cribbage actions: put two cards in the crib, or play a card. The server holds the deck
 * and every hand, so it checks every rule. `version` must match the game the app last
 * saw, so a stale screen can't act twice.
 */
class CribbageController extends Controller
{
    public function store(Request $request, Game $game): GameResource
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['discard', 'play'])],
            'cards' => ['required_if:action,discard', 'array', 'size:2'],
            'cards.*' => ['string', 'size:2'],
            'card' => ['required_if:action,play', 'string', 'size:2'],
            'version' => ['required', 'integer', 'min:0'],
        ]);

        $user = $request->user();
        abort_unless($game->isPlayer($user), 404);
        abort_unless($game->isCribbage(), 409, 'This is not a cribbage game.');

        $game = DB::transaction(function () use ($game, $data, $user) {
            $game = Game::whereKey($game->id)->lockForUpdate()->firstOrFail();

            abort_unless($game->status === Game::ACTIVE, 409, 'This game is not in progress.');
            abort_unless($data['version'] === $game->state['version'], 409, 'Out of sync — reload the game.');

            $state = $game->state;
            $seat = $game->seatOf($user);
            match ($data['action']) {
                'discard' => Cribbage::discard($state, $seat, $data['cards']),
                'play' => Cribbage::play($state, $seat, $data['card']),
            };

            $game->state = $state;
            if ($state['winner']) {
                $game->status = Game::FINISHED;
                $game->result = $state['winner'] === 'white' ? '1-0' : '0-1';
                $game->termination = 'points';
            }
            $game->save();

            return $game;
        });

        GameUpdated::send($game->load(['white', 'black', 'invited']));
        GamePush::moved($game, $user);

        return new GameResource($game);
    }
}
