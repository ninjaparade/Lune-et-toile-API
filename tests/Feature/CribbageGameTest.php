<?php

use App\Events\GameUpdated;
use App\Models\Game;
use App\Models\User;
use App\Support\Cribbage\Cribbage;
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
    expect($mine->json('data.cribbage.hand'))->toBe(Scoring::sorted($game->state['hands']['white']))
        ->and($this->actingAs($andy)->getJson("/api/v1/games/{$game->uid}")->json('data.cribbage.hand'))
        ->toBe(Scoring::sorted($game->state['hands']['black']));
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
    ])->assertOk()->assertJsonPath('data.cribbage.hand', Scoring::sorted(array_slice($hand, 2)));

    Event::assertDispatched(GameUpdated::class, function (GameUpdated $event) {
        $payload = $event->broadcastWith()['game']['cribbage'];

        return $payload['hand'] === null && $payload['kept'] === null;
    });
});

it('rejects a stale play and other people\'s cards, but not a discard that crossed the other player\'s', function () {
    [$yaz, $andy, $game] = cribbageGame();
    $url = "/api/v1/games/{$game->uid}/cribbage";
    $white = $game->state['hands']['white'];

    $this->actingAs($yaz)->postJson($url, ['action' => 'discard', 'cards' => array_slice($game->state['hands']['black'], 0, 2), 'version' => 0])
        ->assertUnprocessable();

    // Both discard at once: Andy's lands first, so Yaz's version is out of date, and that's fine.
    $this->actingAs($andy)->postJson($url, ['action' => 'discard', 'cards' => array_slice($game->state['hands']['black'], 0, 2), 'version' => 0])->assertOk();
    $this->actingAs($yaz)->postJson($url, ['action' => 'discard', 'cards' => array_slice($white, 0, 2), 'version' => 0])->assertOk();
    $this->actingAs($yaz)->postJson($url, ['action' => 'discard', 'cards' => array_slice($white, 2, 2), 'version' => 0])->assertUnprocessable();

    $state = $game->fresh()->state;
    $seat = Cribbage::waitingOn($state)[0];
    $this->actingAs($seat === 'white' ? $yaz : $andy)
        ->postJson($url, ['action' => 'play', 'card' => $state['hands'][$seat][0], 'version' => $state['version'] - 1])
        ->assertConflict();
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

it('advises a player on their own discard only while they are choosing', function () {
    [$yaz, $andy, $game] = cribbageGame();
    $hand = $game->state['hands']['white'];

    $advice = $this->actingAs($yaz)->getJson("/api/v1/games/{$game->uid}/cribbage/advice")->assertOk();
    expect($advice->json('data.options'))->toHaveCount(3)
        ->and(array_diff($advice->json('data.options.0.discard'), $hand))->toBeEmpty();

    $outsider = User::factory()->create();
    $this->actingAs($outsider)->getJson("/api/v1/games/{$game->uid}/cribbage/advice")->assertNotFound();

    $this->actingAs($yaz)->postJson("/api/v1/games/{$game->uid}/cribbage", [
        'action' => 'discard', 'cards' => array_slice($hand, 0, 2), 'version' => $game->state['version'],
    ])->assertOk();
    $this->actingAs($yaz)->getJson("/api/v1/games/{$game->uid}/cribbage/advice")->assertConflict();
});

it('lets cribbage players chat when both have chat turned on', function () {
    [$yaz, $andy, $game] = cribbageGame();
    $yaz->forceFill(['chat_enabled' => true])->save();
    $andy->forceFill(['chat_enabled' => true])->save();

    $this->actingAs($yaz)->postJson("/api/v1/games/{$game->uid}/messages", ['body' => 'Fifteen two!'])->assertCreated();
    $this->actingAs($andy)->getJson("/api/v1/games/{$game->uid}/messages")->assertOk()->assertJsonPath('data.0.body', 'Fifteen two!');
});

it('keeps a separate head-to-head record for cribbage', function () {
    [$yaz, $andy, $game] = cribbageGame();
    $game->update(['status' => Game::FINISHED, 'result' => '1-0', 'termination' => 'points']);
    Game::create(['created_by' => $yaz->id, 'white_id' => $andy->id, 'black_id' => $yaz->id, 'status' => Game::FINISHED, 'result' => '1-0']);

    $this->actingAs($yaz)->getJson("/api/v1/players/{$andy->username}?type=cribbage")
        ->assertJsonPath('data.head_to_head', ['wins' => 1, 'losses' => 0, 'draws' => 0]);
    $this->actingAs($yaz)->getJson("/api/v1/players/{$andy->username}")
        ->assertJsonPath('data.head_to_head', ['wins' => 0, 'losses' => 1, 'draws' => 0]);
});

it('shows a player their cribbage stats', function () {
    [$yaz, $andy, $game] = cribbageGame();
    $state = $game->state;
    $state['stats']['white'] = ['hands' => 4, 'hand_points' => 30, 'best_hand' => 16, 'cribs' => 2, 'crib_points' => 9, 'pegging_points' => 14];
    $game->update(['state' => $state]);

    $this->actingAs($yaz)->getJson("/api/v1/players/{$yaz->username}?type=cribbage")
        ->assertJsonPath('data.stats', ['hands' => 4, 'average_hand' => 7.5, 'average_crib' => 4.5, 'average_pegging' => 3.5, 'best_hand' => 16]);
    $this->actingAs($yaz)->getJson("/api/v1/players/{$yaz->username}")->assertJsonPath('data.stats', null);
});

it('asks only players who count by hand for their count, and gives them a hint', function () {
    [$yaz, $andy] = User::factory()->count(2)->create();
    $yaz->befriend($andy);
    $yaz->forceFill(['preferences' => ['count_by_hand' => true]])->save(); // Andy keeps automatic counting
    $uid = $this->actingAs($yaz)->postJson('/api/v1/games', ['type' => 'cribbage', 'color' => 'white', 'friend_id' => $andy->id])
        ->assertCreated()->json('data.uid');
    $this->actingAs($andy)->postJson("/api/v1/games/{$uid}/accept")->assertOk();
    $this->actingAs($yaz)->getJson("/api/v1/games/{$uid}")->assertJsonPath('data.cribbage.manual_count', true);
    $this->actingAs($andy)->getJson("/api/v1/games/{$uid}")->assertJsonPath('data.cribbage.manual_count', false);

    $game = Game::firstWhere('uid', $uid);
    $state = $game->state;
    pegOut($state);
    $game->update(['state' => $state]);
    if ($state['phase'] !== 'count') {
        return; // someone won in the pegging
    }

    $isDealer = $state['dealer'] === 'white';
    $totals = collect($state['counts'])->where('seat', 'white')->mapWithKeys(fn ($c) => [$c['what'] => $c['total']]);

    // Andy was counted automatically; only Yaz is waited on.
    $this->actingAs($andy)->getJson("/api/v1/games/{$uid}")
        ->assertJsonPath('data.cribbage.phase', 'count')
        ->assertJsonPath('data.cribbage.waiting_on', ['white'])
        ->assertJsonPath('data.cribbage.counted', ['black'])
        ->assertJsonMissingPath('data.cribbage.counts');

    $this->actingAs($yaz)->getJson("/api/v1/games/{$uid}/cribbage/hint")->assertOk()
        ->assertJsonPath('data.hand.total', $totals['hand'])
        ->assertJsonPath('data.crib.total', $isDealer ? $totals['crib'] : null);

    $count = ['action' => 'count', 'version' => $state['version'], 'hand' => $totals['hand'], 'crib' => $isDealer ? $totals['crib'] : null];
    $this->actingAs($yaz)->postJson("/api/v1/games/{$uid}/cribbage", [...$count, 'hand' => $totals['hand'] + 1])->assertUnprocessable();
    $this->actingAs($yaz)->postJson("/api/v1/games/{$uid}/cribbage", $count)->assertOk();
    expect(Game::firstWhere('uid', $uid)->state['phase'])->toBeIn(['discard', 'finished']);
});

it('refuses a hint when it is not time to count', function () {
    [$yaz, , $game] = cribbageGame();

    $this->actingAs($yaz)->getJson("/api/v1/games/{$game->uid}/cribbage/hint")->assertUnprocessable();
});

it('shows hands ace to king, then spades, hearts, diamonds, clubs', function () {
    expect(Scoring::sorted(['KC', '5D', 'AS', '5S', '5C', '5H']))->toBe(['AS', '5S', '5H', '5D', '5C', 'KC']);
});

it('allows only one open cribbage invitation between two players, whoever sent it', function () {
    [$yaz, $andy] = User::factory()->count(2)->create();
    $yaz->befriend($andy);
    $invite = fn (User $from, User $to) => $this->actingAs($from)->postJson('/api/v1/games', ['type' => 'cribbage', 'color' => 'random', 'friend_id' => $to->id]);

    $uid = $invite($yaz, $andy)->assertCreated()->json('data.uid');
    $invite($yaz, $andy)->assertUnprocessable()->assertJsonValidationErrors(['friend_id' => "You've already invited @{$andy->username}"]);
    $invite($andy, $yaz)->assertUnprocessable()->assertJsonValidationErrors(['friend_id' => "@{$yaz->username} has already invited you"]);

    // Chess invitations aren't affected.
    $this->actingAs($andy)->postJson('/api/v1/games', ['color' => 'white', 'friend_id' => $yaz->id])->assertCreated();

    // Once it's answered, a new one can be sent.
    $this->actingAs($andy)->postJson("/api/v1/games/{$uid}/accept")->assertOk();
    $invite($andy, $yaz)->assertCreated();
});
