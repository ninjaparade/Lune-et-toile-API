<?php

use App\Models\User;

it('records which game apps a player uses', function () {
    $user = User::factory()->create(['apps' => null]);

    $this->actingAs($user)->getJson('/api/v1/me')->assertOk();
    expect($user->fresh()->apps)->toBe(['chess']);

    $this->actingAs($user)->withHeader('X-Etoile-App', 'cribbage')->getJson('/api/v1/me')->assertOk();
    expect($user->fresh()->apps)->toBe(['chess', 'cribbage']);
});

it('records the app on sign-up', function () {
    $this->withHeader('X-Etoile-App', 'cribbage')->postJson('/api/v1/register', [
        'name' => 'New Player', 'username' => 'newplayer', 'email' => 'new@example.com', 'password' => 'password123', 'device_name' => 'test',
    ])->assertCreated();

    expect(User::firstWhere('username', 'newplayer')->apps)->toBe(['cribbage']);
});

it('shows friends their apps and only invites friends who have the game', function () {
    $me = User::factory()->create();
    $friend = User::factory()->create(['apps' => ['chess']]);
    $me->befriend($friend);

    $this->actingAs($me)->getJson('/api/v1/friends')->assertJsonPath('data.0.apps', ['chess']);

    $this->actingAs($me)->withHeader('X-Etoile-App', 'cribbage')->postJson('/api/v1/games', [
        'type' => 'cribbage', 'color' => 'random', 'friend_id' => $friend->id,
    ])->assertUnprocessable()->assertJsonPath('errors.friend_id.0', "@{$friend->username} doesn't have Lune et Étoile Cribbage yet. Send them the app first.");

    $this->actingAs($me)->postJson('/api/v1/games', ['color' => 'white', 'friend_id' => $friend->id])->assertCreated();
});
