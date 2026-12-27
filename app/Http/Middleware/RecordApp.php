<?php

namespace App\Http\Middleware;

use App\Models\Game;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Remembers which game apps a player uses, from the X-Etoile-App header the apps send
 * (the chess app predates it, so no header means chess). Friends can then see who has which
 * game, and nobody is invited to a game they can't open.
 */
class RecordApp
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($user = $request->user()) {
            self::record($user, $request->header('X-Etoile-App'));
        }

        return $next($request);
    }

    public static function record(User $user, ?string $app): void
    {
        $app ??= Game::CHESS;
        if (in_array($app, Game::TYPES, true) && ! $user->hasApp($app)) {
            $user->forceFill(['apps' => [...$user->apps ?? [], $app]])->save();
        }
    }
}
