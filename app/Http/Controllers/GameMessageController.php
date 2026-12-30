<?php

namespace App\Http\Controllers;

use App\Events\MessageSent;
use App\Http\Resources\MessageResource;
use App\Models\Game;
use App\Support\GamePush;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Chat between the two players of a game (oldest first).
 */
class GameMessageController extends Controller
{
    private const HISTORY = 200;

    /**
     * The latest messages, or with `after=<id>` only the ones since that message.
     */
    public function index(Request $request, Game $game): AnonymousResourceCollection
    {
        abort_unless($game->isPlayer($request->user()), 404);
        abort_unless($game->chatEnabled(), 403, 'Chat is not enabled for this game.');
        $after = $request->validate(['after' => ['sometimes', 'integer', 'min:0']])['after'] ?? null;

        $messages = $game->messages()
            ->when($after !== null, fn ($query) => $query->where('id', '>', $after))
            ->latest('id')->limit(self::HISTORY)->get()->reverse()->values();

        return MessageResource::collection($messages);
    }

    public function store(Request $request, Game $game): MessageResource
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:500']]);

        $user = $request->user();
        abort_unless($game->isPlayer($user), 404);
        abort_unless($game->white_id && $game->black_id, 409, 'There is no one to chat with yet.');
        abort_if($game->status === Game::FINISHED && $game->termination === 'blocked', 403, 'This conversation has ended.');
        abort_unless($game->chatEnabled(), 403, 'Chat is not enabled for this game.');

        $message = $game->messages()->create(['user_id' => $user->id, 'body' => trim($data['body'])]);

        MessageSent::send($game, $message);
        GamePush::messaged($game, $user);

        return new MessageResource($message);
    }
}
