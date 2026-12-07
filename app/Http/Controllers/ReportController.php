<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

/**
 * Report a player (optionally about a game). Stored with a snapshot of the game's latest
 * messages, and emailed to support so it can be acted on within 24 hours.
 */
class ReportController extends Controller
{
    public function store(Request $request, User $player): JsonResponse
    {
        $me = $request->user();
        abort_if($me->is($player), 422, "You can't report yourself.");

        $data = $request->validate([
            'reason' => ['required', Rule::in(Report::REASONS)],
            'details' => ['nullable', 'string', 'max:1000'],
            'game' => ['nullable', 'string'],
        ]);

        $game = isset($data['game']) ? Game::where('uid', $data['game'])->first() : null;
        $game = $game && $game->isPlayer($me) && $game->isPlayer($player) ? $game : null;

        $report = Report::create([
            'reporter_id' => $me->id,
            'reported_id' => $player->id,
            'game_id' => $game?->id,
            'reason' => $data['reason'],
            'details' => $data['details'] ?? null,
            'reported_username' => $player->username,
            'messages' => $game?->messages()->with('user:id,username')->latest('id')->limit(20)->get()->reverse()
                ->map(fn ($m) => ['from' => $m->user?->username, 'body' => $m->body, 'at' => $m->created_at?->toIso8601String()])
                ->values()->all(),
        ]);

        rescue(fn () => Mail::raw($this->summary($report, $me), fn ($mail) => $mail
            ->to(config('etoile.site.support_email'))
            ->subject("Report #{$report->id}: @{$player->username} ({$report->reason})")));

        return response()->json(['message' => 'Thanks. We’ll review this report within 24 hours.'], 201);
    }

    private function summary(Report $report, User $reporter): string
    {
        $lines = [
            "Reported: @{$report->reported_username} (id {$report->reported_id})",
            "By: @{$reporter->username} (id {$reporter->id})",
            "Reason: {$report->reason}",
            'Details: '.($report->details ?: '—'),
            'Game: '.($report->game_id ?: '—'),
            '',
            'Latest messages:',
        ];
        foreach ($report->messages ?? [] as $m) {
            $lines[] = "  @{$m['from']}: {$m['body']}";
        }

        return implode("\n", $lines)."\n\nBlock/remove with: php artisan tinker, or reply to the reporter.";
    }
}
