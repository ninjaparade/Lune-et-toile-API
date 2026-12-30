<?php

namespace App\Http\Controllers;

use App\Http\Resources\PlayerResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Friends are the people you can invite to games. Adding someone by username or UID
 * makes you friends both ways straight away (no request/approval step).
 */
class FriendController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return PlayerResource::collection($request->user()->friends()->orderBy('name')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'username' => ['required_without:uid', 'nullable', 'string'],
            'uid' => ['required_without:username', 'nullable', 'string'],
        ]);

        abort_if($request->user()->is_demo, 403, "Demo accounts can't add friends.");

        $field = isset($data['uid']) ? 'uid' : 'username';
        $value = Str::lower(trim(ltrim($data[$field], '@')));
        $friend = User::where($field, $value)->first();

        if (! $friend || $friend->is_demo || $friend->isBanned() || $friend->is($request->user()) || $friend->hasBlockWith($request->user())) {
            throw ValidationException::withMessages([$field => $field === 'uid' ? 'No player with that UID.' : 'No player with that username.']);
        }

        $request->user()->befriend($friend);

        return (new PlayerResource($friend))->response()->setStatusCode(201);
    }

    public function destroy(Request $request, User $friend): Response
    {
        $request->user()->unfriend($friend);

        return response()->noContent();
    }
}
