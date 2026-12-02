<?php

use App\Models\Game;
use App\Models\User;
use Database\Seeders\DemoSeeder;

it('deletes an account after checking the password, keeping opponents\' history', function () {
    [$me, $them] = User::factory()->count(2)->create();
    $finished = Game::create(['created_by' => $me->id, 'white_id' => $me->id, 'black_id' => $them->id, 'status' => Game::FINISHED, 'result' => '1-0']);
    $active = Game::create(['created_by' => $me->id, 'white_id' => $me->id, 'black_id' => $them->id, 'status' => Game::ACTIVE]);
    $waiting = Game::create(['created_by' => $me->id, 'white_id' => $me->id, 'invited_id' => $them->id, 'status' => Game::WAITING]);

    $this->actingAs($me)->deleteJson('/api/v1/me', ['password' => 'wrong'])->assertUnprocessable();
    $this->actingAs($me)->deleteJson('/api/v1/me', ['password' => 'password'])->assertNoContent();

    expect(User::find($me->id))->toBeNull()
        ->and(Game::find($waiting->id))->toBeNull()
        ->and($finished->fresh())->white_id->toBeNull()->created_by->toBe($them->id)
        ->and($active->fresh())->status->toBe(Game::FINISHED)->result->toBe('0-1');
});

it('reserves the demo prefix and treats usernames case-insensitively', function () {
    User::factory()->create(['username' => 'yaz']);
    $body = fn ($username) => ['name' => 'X', 'username' => $username, 'email' => "$username@example.com", 'password' => 'password123', 'device_name' => 'test'];

    $this->postJson('/api/v1/register', $body('YAZ'))->assertUnprocessable()->assertJsonValidationErrors('username');
    $this->postJson('/api/v1/register', $body('demo_me'))->assertUnprocessable()->assertJsonValidationErrors('username');
    $this->postJson('/api/v1/register', $body('Newbie'))->assertCreated()->assertJsonPath('user.username', 'newbie');
});

it('seeds an App Review account that can\'t be deleted, friended, or reach real players', function () {
    $this->seed(DemoSeeder::class);
    $review = User::where('username', 'demo_review')->first();
    $real = User::factory()->create();

    expect($review->is_demo)->toBeTrue()
        ->and($review->friends()->pluck('username')->every(fn ($u) => str_starts_with($u, 'demo_')))->toBeTrue()
        ->and(Game::involving($review)->count())->toBe(5);

    $this->actingAs($review)->deleteJson('/api/v1/me', ['password' => 'x'])->assertForbidden();
    $this->actingAs($review)->postJson('/api/v1/friends', ['username' => $real->username])->assertForbidden();
    $this->actingAs($review)->postJson('/api/v1/invitations', ['email' => 'someone@example.com'])->assertForbidden();
    $this->actingAs($real)->postJson('/api/v1/friends', ['username' => 'demo_celeste'])->assertUnprocessable();
    $this->actingAs($real)->postJson('/api/v1/friends', ['uid' => $review->uid])->assertUnprocessable();

    $this->seed(DemoSeeder::class); // re-runnable
    expect(Game::involving($review)->count())->toBe(5);
});
