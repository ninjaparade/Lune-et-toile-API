<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search'));

        $users = User::query()
            ->select('users.*')
            ->when($search, fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->whereLike('username', "%{$search}%")
                ->orWhereLike('email', "%{$search}%")))
            ->addSelect(['games_count' => Game::query()
                ->selectRaw('count(*)')
                ->where(fn (Builder $q) => $q->whereColumn('white_id', 'users.id')->orWhereColumn('black_id', 'users.id'))])
            ->withCount('friends')
            ->withMax('tokens as last_seen_at', 'last_used_at')
            ->latest()
            ->paginate(50)
            ->withQueryString()
            ->through(fn (User $user) => [
                'id' => $user->id,
                'username' => $user->username,
                'email' => $user->email,
                'joined_at' => $user->created_at?->toIso8601String(),
                'last_seen_at' => $user->last_seen_at,
                'games' => $user->games_count,
                'friends' => $user->friends_count,
                'is_demo' => $user->is_demo,
                'is_admin' => $user->is_admin,
                'chat_enabled' => $user->chat_enabled,
            ]);

        return Inertia::render('Users', [
            'users' => $users,
            'search' => $search,
            'stats' => [
                'users' => User::where('is_demo', false)->count(),
                'new_this_week' => User::where('is_demo', false)->where('created_at', '>=', now()->subWeek())->count(),
                'active_games' => Game::where('status', Game::ACTIVE)->count(),
                'finished_games' => Game::where('status', Game::FINISHED)->count(),
            ],
        ]);
    }
}
