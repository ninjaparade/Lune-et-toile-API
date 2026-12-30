<?php

namespace App\Http\Controllers;

use App\Events\GameUpdated;
use App\Http\Resources\GameResource;
use App\Models\Game;
use App\Support\Cribbage\Cribbage;
use App\Support\Cribbage\DiscardAdvisor;
use App\Support\Cribbage\Scoring;
use App\Support\GamePush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Cribbage actions: put two cards in the crib, play a card, or (with manual counting) count your hand. The server holds the deck
 * and every hand, so it checks every rule. To play a card, `version` must match the game the app
 * last saw, so a stale screen can't act twice. Discards and counts happen at the same time for
 * both players and the engine already refuses a second one from the same seat, so the other
 * player's discard or count arriving first isn't a conflict.
 */
class CribbageController extends Controller
{
    public function store(Request $request, Game $game): GameResource
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['discard', 'play', 'count'])],
            'cards' => ['required_if:action,discard', 'array', 'size:2'],
            'cards.*' => ['string', 'size:2'],
            'card' => ['required_if:action,play', 'string', 'size:2'],
            'hand' => ['required_if:action,count', 'integer', 'min:0', 'max:29'],
            'crib' => ['nullable', 'integer', 'min:0', 'max:29'],
            'version' => ['required', 'integer', 'min:0'],
        ]);

        $user = $request->user();
        abort_unless($game->isPlayer($user), 404);
        abort_unless($game->isCribbage(), 409, 'This is not a cribbage game.');

        $game = DB::transaction(function () use ($game, $data, $user) {
            $game = Game::whereKey($game->id)->lockForUpdate()->firstOrFail();

            abort_unless($game->status === Game::ACTIVE, 409, 'This game is not in progress.');
            abort_unless($data['action'] !== 'play' || $data['version'] === $game->state['version'], 409, 'Out of sync. Reload the game.');

            $state = $game->state;
            // Counting is each player's own setting; read it now so a change applies at the next count
            // (never halfway through one, so a count already started finishes the way it began).
            if ($state['phase'] !== 'count') {
                $state['manual'] = $game->countingBySeat();
            }
            $seat = $game->seatOf($user);
            match ($data['action']) {
                'discard' => Cribbage::discard($state, $seat, $data['cards']),
                'play' => Cribbage::play($state, $seat, $data['card']),
                'count' => Cribbage::claim($state, $seat, $data['hand'], $data['crib'] ?? null),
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

        // The players were loaded inside the transaction (for their counting setting).
        GameUpdated::send($game->loadMissing(['white', 'black', 'invited']));
        GamePush::moved($game, $user);

        return new GameResource($game);
    }

    /**
     * While counting by hand: what your hand (and crib, if you're the dealer) is worth.
     */
    public function hint(Request $request, Game $game): JsonResponse
    {
        $user = $request->user();
        abort_unless($game->isPlayer($user), 404);
        abort_unless($game->isCribbage() && $game->status === Game::ACTIVE, 409, 'This is not a cribbage game in progress.');

        return response()->json(['data' => Cribbage::hint($game->state, $game->seatOf($user))]);
    }

    /**
     * The best ways to discard your current six cards, best first (only while you're choosing).
     */
    public function advice(Request $request, Game $game): JsonResponse
    {
        $user = $request->user();
        abort_unless($game->isPlayer($user), 404);
        abort_unless($game->isCribbage() && $game->status === Game::ACTIVE, 409, 'This is not a cribbage game in progress.');

        $state = $game->state;
        $seat = $game->seatOf($user);
        abort_unless($state['phase'] === 'discard' && count($state['hands'][$seat]) === 6, 409, 'There are no cards to discard right now.');

        $options = DiscardAdvisor::rank($state['hands'][$seat], isDealer: $state['dealer'] === $seat);

        return response()->json(['data' => [
            'dealer' => $state['dealer'] === $seat,
            'options' => array_map(fn (array $option) => [...$option, 'discard' => Scoring::sorted($option['discard']), 'keep' => Scoring::sorted($option['keep'])], array_slice($options, 0, 3)),
        ]]);
    }
}
