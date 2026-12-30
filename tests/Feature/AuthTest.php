<?php

use App\Models\User;

it('registers a user and returns a token', function () {
    $response = $this->postJson('/api/v1/register', [
        'name' => 'White Player',
        'username' => 'white',
        'email' => 'White@Example.com',
        'password' => 'password123',
        'device_name' => 'iPhone',
    ]);

    $response->assertCreated()
        ->assertJsonPath('user.username', 'white')
        ->assertJsonPath('user.email', 'white@example.com');
    $this->withToken($response->json('token'))->getJson('/api/v1/me')->assertOk()->assertJsonPath('user.username', 'white');
});

it('rejects a taken username with 422', function () {
    User::factory()->create(['username' => 'white']);

    $this->postJson('/api/v1/register', [
        'name' => 'New', 'username' => 'white', 'email' => 'new@example.com', 'password' => 'password123', 'device_name' => 'iPhone',
    ])->assertUnprocessable()->assertJsonValidationErrors('username');
});

it('logs in with email and password', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password', 'device_name' => 'iPhone'])
        ->assertOk()
        ->assertJsonStructure(['token', 'user' => ['id', 'username', 'email']]);
});

it('rejects a wrong password with 422', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'nope', 'device_name' => 'iPhone'])
        ->assertUnprocessable()->assertJsonValidationErrors('email');
});

it('returns 401 from /me without a token', function () {
    $this->get('/api/v1/me')->assertUnauthorized();
});

it('signs out by revoking only this device\'s token', function () {
    $user = User::factory()->create();
    $phone = $user->createToken('phone')->plainTextToken;
    $ipad = $user->createToken('ipad')->plainTextToken;

    $this->withToken($phone)->deleteJson('/api/v1/session')->assertNoContent();

    auth()->forgetGuards();
    $this->withToken($phone)->getJson('/api/v1/me')->assertUnauthorized();
    auth()->forgetGuards();
    $this->withToken($ipad)->getJson('/api/v1/me')->assertOk();
});

it('records when a token was last used at most every five minutes', function () {
    $token = User::factory()->create()->createToken('phone');
    $use = function () use ($token) {
        auth()->forgetGuards();
        $this->withToken($token->plainTextToken)->getJson('/api/v1/me')->assertOk();

        return $token->accessToken->fresh()->last_used_at;
    };

    $first = $use();
    $this->travel(2)->minutes();
    expect($use()->equalTo($first))->toBeTrue();
    $this->travel(4)->minutes();
    expect($use()->greaterThan($first))->toBeTrue();
});
