<?php

use App\Events\GameUpdated;
use App\Models\Game;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Event;

it('deletes an account after checking the password, keeping opponents\' history', function () {
    [$me, $them] = User::factory()->count(2)->create();
    $email = $me->email;
    $finished = Game::create(['created_by' => $me->id, 'white_id' => $me->id, 'black_id' => $them->id, 'status' => Game::FINISHED, 'result' => '1-0']);
    $active = Game::create(['created_by' => $me->id, 'white_id' => $me->id, 'black_id' => $them->id, 'status' => Game::ACTIVE]);
    $waiting = Game::create(['created_by' => $me->id, 'white_id' => $me->id, 'invited_id' => $them->id, 'status' => Game::WAITING]);

    $this->withoutDefer();
    Event::fake([GameUpdated::class]);

    $this->actingAs($me)->deleteJson('/api/v1/me', ['password' => 'wrong'])->assertUnprocessable();
    $this->actingAs($me)->deleteJson('/api/v1/me', ['password' => 'password'])->assertNoContent();

    // Only the games that changed are broadcast; the waiting one as deleted.
    Event::assertDispatchedTimes(GameUpdated::class, 2);
    Event::assertDispatched(GameUpdated::class, fn (GameUpdated $event) => $event->game->is($waiting) && $event->deleted);

    $deleted = User::withTrashed()->find($me->id);

    expect(User::find($me->id))->toBeNull()
        ->and($deleted->name)->toBe('Deleted player')
        ->and($deleted->email)->not->toBe($email)
        ->and($deleted->username)->toBe($me->username)
        ->and(Game::find($waiting->id))->toBeNull()
        ->and($finished->fresh())->white_id->toBe($me->id)
        ->and($active->fresh())->status->toBe(Game::FINISHED)->result->toBe('0-1');

    // The opponent still sees the game, and who it was against.
    $this->actingAs($them)->getJson("/api/v1/games/{$finished->uid}")
        ->assertOk()->assertJsonPath('data.white.name', 'Deleted player');

    // The account can't sign in or be friended, and its username is free for someone new.
    $this->postJson('/api/v1/login', ['email' => $email, 'password' => 'password'])->assertUnprocessable();
    $this->actingAs($them)->postJson('/api/v1/friends', ['username' => $me->username])->assertUnprocessable();
    auth()->forgetGuards();
    $this->postJson('/api/v1/register', ['name' => 'New', 'username' => $me->username, 'email' => 'new@example.com', 'password' => 'password123', 'password_confirmation' => 'password123', 'device_name' => 'test'])
        ->assertCreated();
    $this->actingAs($them)->postJson('/api/v1/friends', ['username' => $me->username])->assertCreated()->assertJsonPath('data.name', 'New');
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
        ->and(Game::ofType('chess')->involving($review)->count())->toBe(5)
        ->and(Game::ofType('cribbage')->involving($review)->count())->toBe(5)
        ->and($review->pendingCount('cribbage'))->toBe(3); // two turns and an invitation

    $this->actingAs($review)->deleteJson('/api/v1/me', ['password' => 'x'])->assertForbidden();
    $this->actingAs($review)->postJson('/api/v1/friends', ['username' => $real->username])->assertForbidden();
    $this->actingAs($review)->postJson('/api/v1/invitations', ['email' => 'someone@example.com'])->assertForbidden();
    $this->actingAs($real)->postJson('/api/v1/friends', ['username' => 'demo_celeste'])->assertUnprocessable();
    $this->actingAs($real)->postJson('/api/v1/friends', ['uid' => $review->uid])->assertUnprocessable();

    $this->seed(DemoSeeder::class); // re-runnable
    expect(Game::involving($review)->count())->toBe(10);
});
