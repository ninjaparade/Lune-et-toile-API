<?php

namespace App\Http\Controllers;

use App\Http\Resources\PlayerResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Blocking: the blocked player can't friend, invite or message you, and games between you end.
 */
class BlockController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return PlayerResource::collection($request->user()->blocked()->orderBy('username')->get());
    }

    public function store(Request $request, User $player): Response
    {
        abort_if($request->user()->is($player), 422, "You can't block yourself.");
        $request->user()->block($player);

        return response()->noContent();
    }

    public function destroy(Request $request, User $player): Response
    {
        $request->user()->blocked()->detach($player->id);

        return response()->noContent();
    }
}
