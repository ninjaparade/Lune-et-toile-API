<?php

namespace App\Http\Controllers;

use App\Events\GameUpdated;
use App\Http\Resources\GameResource;
use App\Models\Game;
use App\Models\User;
use App\Support\Cribbage\Cribbage;
use App\Support\GamePush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GameController extends Controller
{
    private const RELATIONS = ['white', 'black', 'invited'];

    private const FINISHED_LIMIT = 100;

    /**
     * The player's games, newest first. With `finished=N`: every open game plus the N most
     * recently finished (and `meta.finished_total`). With `status=finished`: only finished
     * games (the latest 100). With neither (older app builds): every game.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'finished' => ['sometimes', 'integer', 'min:1', 'max:'.self::FINISHED_LIMIT],
            'status' => ['sometimes', Rule::in([Game::FINISHED])],
        ]);
        $games = fn () => Game::ofType(Game::typeFrom($request))->involving($request->user())->with(self::RELATIONS)->latest('updated_at');

        if (isset($data['status'])) {
            return GameResource::collection($games()->where('status', Game::FINISHED)->limit(self::FINISHED_LIMIT)->get());
        }
        if (! isset($data['finished'])) {
            return GameResource::collection($games()->get());
        }

        $open = $games()->where('status', '!=', Game::FINISHED)->get();
        $finished = $games()->where('status', Game::FINISHED)->limit($data['finished'])->get();

        return GameResource::collection($open->concat($finished)->sortByDesc('updated_at')->values())->additional(['meta' => [
            'finished_total' => $finished->count() < $data['finished']
                ? $finished->count()
                : Game::ofType(Game::typeFrom($request))->involving($request->user())->where('status', Game::FINISHED)->count(),
        ]]);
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
        ]);
        $type = $data['type'] ?? Game::CHESS;

        $user = $request->user();
        $color = $data['color'] === 'random' ? (random_int(0, 1) ? 'white' : 'black') : $data['color'];

        $game = Game::create([
            'type' => $type,
            // Cribbage keeps the length here until the cards are dealt on accept.
            'state' => $type === Game::CRIBBAGE
                ? ['target' => $data['target'] ?? Cribbage::DEFAULT_TARGET]
                : null,
            'created_by' => $user->id,
            "{$color}_id" => $user->id,
            'invited_id' => isset($data['friend_id']) ? $this->invitable($user, $data['friend_id'], $type)->id : null,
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

    /**
     * Your record against the other player of this game (for the game-over screen).
     */
    public function headToHead(Request $request, Game $game): JsonResponse
    {
        $user = $request->user();
        abort_unless($game->isPlayer($user), 404);
        $opponent = $game->white_id === $user->id ? $game->black : $game->white;
        abort_unless($opponent !== null, 404);

        return response()->json(['data' => $user->record($opponent, $game->type)]);
    }

    public function invite(Request $request, Game $game): GameResource
    {
        $user = $request->user();
        abort_unless($game->isPlayer($user), 404);
        abort_unless($game->status === Game::WAITING, 409, 'This game already has two players.');

        $data = $request->validate(['friend_id' => ['required', 'integer']]);
        $game->update(['invited_id' => $this->invitable($user, $data['friend_id'], $game->type, except: $game)->id]);
        GameUpdated::send($game->load(self::RELATIONS));
        GamePush::invited($game);

        return new GameResource($game);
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
                ? Cribbage::start($game->state['target'] ?? Cribbage::DEFAULT_TARGET, manual: $game->countingBySeat())
                : $game->state,
        ]);
        GameUpdated::send($game->load(self::RELATIONS));
        GamePush::accepted($game, $user);

        return new GameResource($game);
    }

    public function decline(Request $request, Game $game): GameResource
    {
        abort_unless($game->invited_id === $request->user()->id, 404);

        if ($game->isCribbage()) {
            // The cribbage app can't offer a game to someone else, so a declined one would only sit in
            // the creator's list looking like a pending invitation. (Chess keeps it for another friend.)
            GameUpdated::send($game->load(self::RELATIONS), deleted: true);
            $game->delete();
        } else {
            $game->update(['invited_id' => null]);
            GameUpdated::send($game->load(self::RELATIONS));
        }
        GamePush::declined($game);

        return new GameResource($game);
    }

    /**
     * Cancel a game nobody has joined yet (withdrawing any invitation) and delete it.
     */
    public function destroy(Request $request, Game $game): Response
    {
        abort_unless($game->created_by === $request->user()->id, 404);
        abort_unless($game->status === Game::WAITING, 409, 'This game has already started.');

        // Tell the invitee's games list before the row disappears.
        GameUpdated::send($game->load(self::RELATIONS), deleted: true);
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

        return new GameResource($game);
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

    /**
     * A friend you may invite. In cribbage there's only ever one open invitation between two
     * players, whoever sent it: answer or cancel that one first.
     */
    private function invitable(User $user, int $friendId, string $type, ?Game $except = null): User
    {
        $friend = $this->friendOf($user, $friendId, $type);

        if ($type === Game::CRIBBAGE) {
            $open = Game::ofType($type)->where('status', Game::WAITING)
                ->when($except, fn ($query) => $query->whereKeyNot($except->id))
                ->where(fn ($query) => $query
                    ->where(fn ($q) => $q->where('invited_id', $friend->id)->where(fn ($q) => $q->where('white_id', $user->id)->orWhere('black_id', $user->id)))
                    ->orWhere(fn ($q) => $q->where('invited_id', $user->id)->where(fn ($q) => $q->where('white_id', $friend->id)->orWhere('black_id', $friend->id))))
                ->first();

            if ($open) {
                throw ValidationException::withMessages(['friend_id' => $open->invited_id === $user->id
                    ? "@{$friend->username} has already invited you. Accept or decline that invitation first."
                    : "You've already invited @{$friend->username}. Wait for them to answer, or cancel that invitation first."]);
            }
        }

        return $friend;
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
