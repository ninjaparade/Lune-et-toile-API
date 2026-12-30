<?php

namespace App\Http\Controllers;

use App\Mail\InviteMail;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InvitationController extends Controller
{
    /**
     * Invite someone by email. An existing player is added as a friend straight away; anyone
     * else gets an invitation that turns into a friendship when they sign up with that address.
     * The response is the same either way so this can't be used to probe who has an account.
     */
    public function store(Request $request): JsonResponse
    {
        $request->merge(['email' => Str::lower((string) $request->input('email'))]);
        $email = $request->validate(['email' => ['required', 'string', 'email', 'max:255']])['email'];

        $me = $request->user();
        abort_if($me->is_demo, 403, "Demo accounts can't invite anyone.");
        if ($email === $me->email) {
            throw ValidationException::withMessages(['email' => "That's your own email."]);
        }

        $existing = User::where('email', $email)->first();
        if ($existing?->is_demo) {
            throw ValidationException::withMessages(['email' => 'No player with that email.']);
        }
        if ($existing?->isBanned() || $existing?->hasBlockWith($me)) {
            // Don't reveal the block or ban: answer as usual, but send nothing.
            return response()->json(['message' => "Invite sent to {$email}."], 202);
        }
        if ($existing) {
            $me->befriend($existing);
        } else {
            Invitation::firstOrCreate(['inviter_id' => $me->id, 'email' => $email])->touch();
        }

        Mail::to($email)->send(new InviteMail($me, hasAccount: (bool) $existing));

        return response()->json(['message' => "Invite sent to {$email}."], 202);
    }
}
