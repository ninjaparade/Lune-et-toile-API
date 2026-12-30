<?php

namespace App\Http\Controllers\Admin;

use App\Events\GameUpdated;
use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\Message;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every game, chess and cribbage: look one up, read its moves and chat, end it or delete it.
 */
class GameController extends Controller
{
    private const PLAYERS = ['white:id,username', 'black:id,username', 'invited:id,username'];

    private const STATUSES = [Game::WAITING, Game::ACTIVE, Game::FINISHED];

    public function index(Request $request): Response
    {
        $search = trim(ltrim((string) $request->query('search'), '@'));
        $type = in_array($request->query('type'), Game::TYPES, true) ? $request->query('type') : null;
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : null;

        $games = Game::query()
            ->with(self::PLAYERS)
            ->withCount('messages')
            ->when($type, fn (Builder $q) => $q->where('type', $type))
            ->when($status, fn (Builder $q) => $q->where('status', $status))
            ->when($search, function (Builder $q) use ($search) {
                $players = User::withTrashed()->whereLike('username', "%{$search}%")->select('id');
                $q->where(fn (Builder $q) => $q
                    ->where('uid', Str::lower($search))
                    ->orWhereIn('white_id', $players)
                    ->orWhereIn('black_id', $players)
                    ->orWhereIn('invited_id', $players));
            })
            ->latest('updated_at')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (Game $game) => $this->row($game));

        return Inertia::render('Games', [
            'games' => $games,
            'filters' => ['search' => $search, 'type' => $type, 'status' => $status],
        ]);
    }

    public function show(Game $game): Response
    {
        $game->load(self::PLAYERS)->loadCount('messages');

        return Inertia::render('Game', [
            'game' => [
                ...$this->row($game),
                'created_by' => collect([$game->white, $game->black, $game->invited])->firstWhere('id', $game->created_by)?->username,
                'moves' => $game->moves ?? [],
                // All of it, hands included: an admin may need it to look into a cheating report.
                'state' => $game->state,
            ],
            'messages' => $game->messages()->with('user:id,username')->oldest('id')->get()->map(fn (Message $message) => [
                'id' => $message->id,
                'from' => $message->user?->username,
                'body' => $message->body,
                'at' => $message->created_at?->toIso8601String(),
            ]),
            'reports' => Report::where('game_id', $game->id)->latest('id')->get()->map(fn (Report $report) => [
                'id' => $report->id,
                'reason' => $report->reason,
                'reported' => $report->reported_username,
                'at' => $report->created_at?->toIso8601String(),
                'resolved' => $report->resolved_at !== null,
            ]),
        ]);
    }

    /**
     * Stop a game in progress without a result (the apps show "Game ended"; records ignore it).
     */
    public function end(Game $game): RedirectResponse
    {
        if ($game->status !== Game::ACTIVE) {
            return back()->with('error', 'Only a game in progress can be ended.');
        }

        $game->update(['status' => Game::FINISHED, 'result' => '*', 'termination' => 'admin']);
        GameUpdated::send($game->load(['white', 'black', 'invited']));

        return back()->with('success', 'Game ended with no result.');
    }

    /**
     * Delete a game and its chat. Reports keep their snapshot of the messages.
     */
    public function destroy(Game $game): RedirectResponse
    {
        GameUpdated::send($game->load(['white', 'black', 'invited']), deleted: true);
        $game->delete();

        // Back to the list as it was (filters and page), unless that was this game's own page.
        $previous = url()->previous(route('admin.games.index'));

        return redirect($previous === route('admin.games.show', $game) ? route('admin.games.index') : $previous)
            ->with('success', 'Game deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Game $game): array
    {
        $scores = $game->isCribbage() ? ($game->state['scores'] ?? null) : null;

        return [
            'uid' => $game->uid,
            'type' => $game->type,
            'status' => $game->status,
            'result' => $game->result,
            'termination' => $game->termination,
            'white' => $game->white?->username,
            'black' => $game->black?->username,
            'invited' => $game->invited?->username,
            'progress' => $game->isCribbage()
                ? ($scores ? "{$scores['white']}–{$scores['black']} of ".($game->state['target'] ?? 121) : null)
                : count($game->moves ?? []).' moves',
            'messages' => $game->messages_count,
            'created_at' => $game->created_at?->toIso8601String(),
            'updated_at' => $game->updated_at?->toIso8601String(),
        ];
    }
}
