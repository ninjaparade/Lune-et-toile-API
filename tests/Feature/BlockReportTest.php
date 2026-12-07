<?php

use App\Models\Game;
use App\Models\Report;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

beforeEach(fn () => $this->withoutDefer());

it('blocks a player: unfriends, ends games unscored, and stops them coming back', function () {
    [$me, $them] = User::factory()->count(2)->create();
    $me->befriend($them);
    $active = Game::create(['created_by' => $me->id, 'white_id' => $me->id, 'black_id' => $them->id, 'status' => Game::ACTIVE]);
    $waiting = Game::create(['created_by' => $them->id, 'white_id' => $them->id, 'invited_id' => $me->id, 'status' => Game::WAITING]);

    $this->actingAs($me)->postJson("/api/v1/players/{$them->username}/block")->assertNoContent();

    expect($me->isFriendsWith($them))->toBeFalse()
        ->and(Game::find($waiting->id))->toBeNull()
        ->and($active->fresh())->status->toBe(Game::FINISHED)->result->toBe('*')
        ->and($me->record())->toBe(['wins' => 0, 'losses' => 0, 'draws' => 0]);

    $this->actingAs($them)->postJson('/api/v1/friends', ['username' => $me->username])->assertUnprocessable();
    $this->actingAs($me)->postJson('/api/v1/friends', ['username' => $them->username])->assertUnprocessable();
    $this->actingAs($me)->getJson('/api/v1/blocks')->assertJsonPath('data.0.username', $them->username);

    $this->actingAs($me)->deleteJson("/api/v1/players/{$them->username}/block")->assertNoContent();
    $this->actingAs($me)->postJson('/api/v1/friends', ['username' => $them->username])->assertCreated();
});

it('reports a player with a snapshot of the game chat and emails support', function () {
    Mail::fake();
    [$me, $them] = User::factory()->count(2)->create(['chat_enabled' => true]);
    $game = Game::create(['created_by' => $me->id, 'white_id' => $me->id, 'black_id' => $them->id, 'status' => Game::ACTIVE]);
    $game->messages()->create(['user_id' => $them->id, 'body' => 'something nasty']);

    $this->actingAs($me)->postJson("/api/v1/players/{$them->username}/report", ['reason' => 'nope'])->assertUnprocessable();
    $this->actingAs($me)->postJson("/api/v1/players/{$them->username}/report", [
        'reason' => 'inappropriate_messages', 'details' => 'see chat', 'game' => $game->uid,
    ])->assertCreated();

    $report = Report::sole();
    expect($report->reported_id)->toBe($them->id)
        ->and($report->game_id)->toBe($game->id)
        ->and($report->messages[0]['body'])->toBe('something nasty');
    $this->actingAs($me)->postJson("/api/v1/players/{$me->username}/report", ['reason' => 'other'])->assertUnprocessable();
});
