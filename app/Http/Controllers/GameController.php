<?php

namespace App\Http\Controllers;

use App\Events\GameUpdated;
use App\Http\Resources\GameResource;
use App\Models\Game;
use App\Models\User;
use App\Support\Cribbage\Cribbage;
use App\Support\GamePush;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GameController extends Controller
{
    private const RELATIONS = ['white', 'black', 'invited'];

    public function index(Request $request): AnonymousResourceCollection
    {
        $games = Game::ofType(Game::typeFrom($request))->involving($request->user())->with(self::RELATIONS)->latest('updated_at')->get();

        return GameResource::collection($games);
    }

    /**
     * Create a game as white, black or random. Optionally invite a friend in the same call.
     */
    public function store(Request $request): GameResource
    {
        $data = $request->validate([
            'color' => ['required', Rule::in(['white', 'black', 'random'])],
            'friend_id' => ['nullable', 'integer'],
            'type' => ['nullable', Rule::in(Game::TYPES)],
            'target' => ['nullable', 'integer', Rule::in(Cribbage::TARGETS)],
            'manual_count' => ['nullable', 'boolean'],
        ]);
        $type = $data['type'] ?? Game::CHESS;

        $user = $request->user();
        $color = $data['color'] === 'random' ? (random_int(0, 1) ? 'white' : 'black') : $data['color'];

        $game = Game::create([
            'type' => $type,
            // Cribbage keeps the length here until the cards are dealt on accept.
            'state' => $type === Game::CRIBBAGE
                ? ['target' => $data['target'] ?? Cribbage::DEFAULT_TARGET, 'manual_count' => (bool) ($data['manual_count'] ?? false)]
                : null,
            'created_by' => $user->id,
            "{$color}_id" => $user->id,
            'invited_id' => isset($data['friend_id']) ? $this->friendOf($user, $data['friend_id'], $type)->id : null,
        ]);

        GameUpdated::send($game->refresh()->load(self::RELATIONS));
        if ($game->invited) {
            GamePush::invited($game);
        }

        return new GameResource($game);
    }

    public function show(Request $request, Game $game): GameResource
    {
        abort_unless($game->canBeSeenBy($request->user()), 404);

        return new GameResource($game->load(self::RELATIONS));
    }

    public function invite(Request $request, Game $game): GameResource
    {
        $user = $request->user();
        abort_unless($game->isPlayer($user), 404);
        abort_unless($game->status === Game::WAITING, 409, 'This game already has two players.');

        $data = $request->validate(['friend_id' => ['required', 'integer']]);
        $game->update(['invited_id' => $this->friendOf($user, $data['friend_id'], $game->type)->id]);
        GameUpdated::send($game->load(self::RELATIONS));
        GamePush::invited($game);

        return new GameResource($game->load(self::RELATIONS));
    }

    public function accept(Request $request, Game $game): GameResource
    {
        $user = $request->user();
        abort_unless($game->invited_id === $user->id, 404);
        abort_unless($game->status === Game::WAITING, 409, 'This game already has two players.');

        $game->update([
            $game->white_id ? 'black_id' : 'white_id' => $user->id,
            'invited_id' => null,
            'status' => Game::ACTIVE,
            'state' => $game->isCribbage()
                ? Cribbage::start($game->state['target'] ?? Cribbage::DEFAULT_TARGET, manualCount: $game->state['manual_count'] ?? false)
                : $game->state,
        ]);
        GameUpdated::send($game->load(self::RELATIONS));
        GamePush::accepted($game, $user);

        return new GameResource($game->load(self::RELATIONS));
    }

    public function decline(Request $request, Game $game): GameResource
    {
        abort_unless($game->invited_id === $request->user()->id, 404);

        $game->update(['invited_id' => null]);
        GameUpdated::send($game->load(self::RELATIONS));
        GamePush::declined($game);

        return new GameResource($game->load(self::RELATIONS));
    }

    /**
     * Cancel a game nobody has joined yet (withdrawing any invitation) and delete it.
     */
    public function destroy(Request $request, Game $game): Response
    {
        abort_unless($game->created_by === $request->user()->id, 404);
        abort_unless($game->status === Game::WAITING, 409, 'This game has already started.');

        // Tell the invitee's games list before the row disappears.
        GameUpdated::send($game->load(self::RELATIONS));
        $game->delete();

        return response()->noContent();
    }

    public function resign(Request $request, Game $game): GameResource
    {
        $user = $request->user();
        abort_unless($game->isPlayer($user), 404);
        abort_unless($game->status === Game::ACTIVE, 409, 'This game is not in progress.');

        $game->update([
            'status' => Game::FINISHED,
            'result' => $game->white_id === $user->id ? '0-1' : '1-0',
            'termination' => 'resignation',
        ]);
        GameUpdated::send($game->load(self::RELATIONS));
        GamePush::resigned($game, $user);

        return new GameResource($game->load(self::RELATIONS));
    }

    /**
     * Remind the opponent it's their move. Once per cooldown (config etoile.nudge_cooldown_minutes) per side.
     */
    public function nudge(Request $request, Game $game): GameResource
    {
        $user = $request->user();
        abort_unless($game->isPlayer($user), 404);
        abort_unless($game->status === Game::ACTIVE, 409, 'This game is not in progress.');
        $opponentId = $game->white_id === $user->id ? $game->black_id : $game->white_id;
        abort_unless(in_array($opponentId, $game->playerIdsToAct(), true), 409, "It's your move.");

        $color = $game->white_id === $user->id ? 'white' : 'black';
        if ($next = $game->nextNudgeAt($color)) {
            abort(429, 'You can nudge again in '.(int) ceil(now()->diffInSeconds($next) / 60).' min.');
        }

        $game->forceFill(["{$color}_nudged_at" => now()])->save();
        GamePush::nudged($game, $user);

        return new GameResource($game->load(self::RELATIONS));
    }

    private function friendOf(User $user, int $friendId, string $type): User
    {
        $friend = $user->friends()->whereKey($friendId)->first();

        if (! $friend) {
            throw ValidationException::withMessages(['friend_id' => 'You can only invite your friends.']);
        }
        if (! $friend->hasApp($type)) {
            $game = $type === Game::CRIBBAGE ? 'Lune et Étoile Cribbage' : 'Lune et Étoile Chess';
            throw ValidationException::withMessages(['friend_id' => "@{$friend->username} doesn't have {$game} yet. Send them the app first."]);
        }

        return $friend;
    }
}
