<?php

use App\Events\GameUpdated;
use App\Models\Game;
use App\Models\User;
use App\Support\Cribbage\Scoring;
use Illuminate\Support\Facades\Event;

function cribbageGame(int $target = 121): array
{
    [$yaz, $andy] = User::factory()->count(2)->create();
    $yaz->befriend($andy);

    $uid = test()->actingAs($yaz)->postJson('/api/v1/games', [
        'type' => 'cribbage', 'color' => 'white', 'friend_id' => $andy->id, 'target' => $target,
    ])->assertCreated()->json('data.uid');
    test()->actingAs($andy)->postJson("/api/v1/games/{$uid}/accept")->assertOk();

    return [$yaz, $andy, Game::firstWhere('uid', $uid)];
}

it('deals when the invite is accepted and shows each player only their own hand', function () {
    [$yaz, $andy, $game] = cribbageGame(61);

    $mine = $this->actingAs($yaz)->getJson("/api/v1/games/{$game->uid}")->assertOk();
    $mine->assertJsonPath('data.type', 'cribbage')
        ->assertJsonPath('data.cribbage.target', 61)
        ->assertJsonPath('data.cribbage.phase', 'discard')
        ->assertJsonMissingPath('data.cribbage.deck')
        ->assertJsonMissingPath('data.cribbage.crib');
    expect($mine->json('data.cribbage.hand'))->toBe($game->state['hands']['white'])
        ->and($this->actingAs($andy)->getJson("/api/v1/games/{$game->uid}")->json('data.cribbage.hand'))
        ->toBe($game->state['hands']['black']);
});

it('defaults to 121 points', function () {
    [$yaz, $andy] = User::factory()->count(2)->create();
    $yaz->befriend($andy);

    $response = $this->actingAs($yaz)->postJson('/api/v1/games', ['type' => 'cribbage', 'color' => 'white', 'friend_id' => $andy->id]);

    expect(Game::firstWhere('uid', $response->json('data.uid'))->state['target'])->toBe(121);
});

it('never broadcasts a hand', function () {
    [$yaz, , $game] = cribbageGame();
    $hand = $game->state['hands']['white'];
    Event::fake([GameUpdated::class]);

    $this->actingAs($yaz)->postJson("/api/v1/games/{$game->uid}/cribbage", [
        'action' => 'discard', 'cards' => array_slice($hand, 0, 2), 'version' => 0,
    ])->assertOk()->assertJsonPath('data.cribbage.hand', array_slice($hand, 2));

    Event::assertDispatched(GameUpdated::class, function (GameUpdated $event) {
        $payload = $event->broadcastWith()['game']['cribbage'];

        return $payload['hand'] === null && $payload['kept'] === null;
    });
});

it('rejects stale versions and other people\'s turns', function () {
    [$yaz, $andy, $game] = cribbageGame();
    $hand = $game->state['hands']['white'];

    $this->actingAs($yaz)->postJson("/api/v1/games/{$game->uid}/cribbage", [
        'action' => 'discard', 'cards' => array_slice($hand, 0, 2), 'version' => 5,
    ])->assertConflict();

    $this->actingAs($yaz)->postJson("/api/v1/games/{$game->uid}/cribbage", [
        'action' => 'discard', 'cards' => array_slice($game->state['hands']['black'], 0, 2), 'version' => 0,
    ])->assertUnprocessable();
});

it('plays a game through the API to the finish and records the result', function () {
    [$yaz, $andy, $game] = cribbageGame(61);
    $players = ['white' => $yaz, 'black' => $andy];

    for ($i = 0; $i < 2000 && $game->status === Game::ACTIVE; $i++) {
        $state = $game->state;
        $seat = $state['phase'] === 'discard'
            ? (count($state['hands']['white']) === 6 ? 'white' : 'black')
            : $state['pegging']['turn'];
        $hand = $state['hands'][$seat];
        $body = $state['phase'] === 'discard'
            ? ['action' => 'discard', 'cards' => array_slice($hand, 0, 2)]
            : ['action' => 'play', 'card' => collect($hand)->first(fn ($c) => $state['pegging']['count'] + Scoring::value($c) <= 31)];

        $this->actingAs($players[$seat])->postJson("/api/v1/games/{$game->uid}/cribbage", [...$body, 'version' => $state['version']])->assertOk();
        $game->refresh();
    }

    expect($game->status)->toBe(Game::FINISHED)->and($game->termination)->toBe('points');
    $winner = $game->result === '1-0' ? $yaz : $andy;
    expect($winner->record(type: 'cribbage')['wins'])->toBe(1)
        ->and($winner->record())->toBe(['wins' => 0, 'losses' => 0, 'draws' => 0]);
});

it('keeps chess and cribbage games apart', function () {
    [$yaz, , $game] = cribbageGame();

    expect($this->actingAs($yaz)->getJson('/api/v1/games')->json('data'))->toBe([])
        ->and($this->actingAs($yaz)->getJson('/api/v1/games?type=cribbage')->json('data.0.uid'))->toBe($game->uid);

    $this->actingAs($yaz)->postJson("/api/v1/games/{$game->uid}/moves", ['uci' => 'e2e4', 'ply' => 0])->assertConflict();
});

it('counts cribbage turns in the cribbage badge only', function () {
    [$yaz, , $game] = cribbageGame();

    expect($yaz->pendingCount('cribbage'))->toBe(1)->and($yaz->pendingCount())->toBe(0);
});
