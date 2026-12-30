<?php

use App\Enums\DatabaseBackupStatus;
use App\Events\GameUpdated;
use App\Models\DatabaseBackup;
use App\Models\Game;
use App\Models\Report;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function admin(): User
{
    return User::factory()->create(['is_admin' => true]);
}

it('sends guests to the sign-in page', function () {
    $this->get('/admin/users')->assertRedirect('/admin/login');
    $this->get('/admin/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Login'));
});

it('only lets admins sign in', function () {
    $player = User::factory()->create(['password' => 'secret-password']);
    $this->post('/admin/login', ['email' => $player->email, 'password' => 'secret-password'])->assertSessionHasErrors('email');
    $this->assertGuest();

    $player->forceFill(['is_admin' => true])->save();
    $this->post('/admin/login', ['email' => $player->email, 'password' => 'secret-password'])->assertRedirect('/admin/users');
    $this->assertAuthenticatedAs($player);
});

it('keeps players out even when signed in', function () {
    $this->actingAs(User::factory()->create())->get('/admin/users')->assertForbidden();
});

it('lists and searches users', function () {
    User::factory()->create(['username' => 'celeste']);
    User::factory()->create(['username' => 'theo']);

    $this->actingAs(admin())->get('/admin/users?search=cel')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Users')
        ->has('users.data', 1)
        ->where('users.data.0.username', 'celeste')
        ->has('stats'));
});

it('requests one backup at a time', function () {
    $admin = admin();

    $this->actingAs($admin)->post('/admin/backups')->assertSessionHas('success');
    $this->actingAs($admin)->post('/admin/backups')->assertSessionHas('error');

    expect(DatabaseBackup::count())->toBe(1)
        ->and(DatabaseBackup::first()->status)->toBe(DatabaseBackupStatus::Pending);
});

it('downloads and deletes a finished backup', function () {
    Storage::fake('r2');
    $backup = DatabaseBackup::factory()->create();
    Storage::disk('r2')->put($backup->object_key, 'dump');

    $this->actingAs(admin())->get("/admin/backups/{$backup->id}/download")->assertRedirect();
    $this->actingAs(admin())->delete("/admin/backups/{$backup->id}")->assertSessionHas('success');

    Storage::disk('r2')->assertMissing($backup->object_key);
    expect(DatabaseBackup::count())->toBe(0);
});

it('sends last seen with its time zone', function () {
    $player = User::factory()->create(['username' => 'celeste']);
    $player->createToken('phone')->accessToken->forceFill(['last_used_at' => '2026-12-30 16:00:00'])->save();

    $this->actingAs(admin())->get('/admin/users?search=celeste')->assertInertia(fn (Assert $page) => $page
        ->where('users.data.0.last_seen_at', '2026-12-30T16:00:00+00:00'));
});

it('lists, filters and shows games with their chat', function () {
    [$yaz, $andy] = User::factory()->count(2)->create();
    $chess = Game::create(['created_by' => $yaz->id, 'white_id' => $yaz->id, 'black_id' => $andy->id, 'status' => Game::ACTIVE, 'moves' => ['e2e4', 'e7e5']]);
    $chess->messages()->create(['user_id' => $andy->id, 'body' => 'Good luck']);
    Game::create(['type' => Game::CRIBBAGE, 'state' => ['target' => 121], 'created_by' => $andy->id, 'white_id' => $andy->id, 'invited_id' => $yaz->id]);

    $this->actingAs(admin())->get('/admin/games?type=chess&search=@'.$andy->username)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Games')
        ->has('games.data', 1)
        ->where('games.data.0.uid', $chess->uid)
        ->where('games.data.0.progress', '2 moves')
        ->where('games.data.0.messages', 1));

    $this->actingAs(admin())->get("/admin/games/{$chess->uid}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Game')
        ->where('game.moves', ['e2e4', 'e7e5'])
        ->where('game.created_by', $yaz->username)
        ->where('messages.0.body', 'Good luck'));
});

it('ends a game in progress without a result, and deletes games', function () {
    $this->withoutDefer();
    Event::fake([GameUpdated::class]);
    [$yaz, $andy] = User::factory()->count(2)->create();
    $game = Game::create(['created_by' => $yaz->id, 'white_id' => $yaz->id, 'black_id' => $andy->id, 'status' => Game::ACTIVE]);

    $this->actingAs(admin())->post("/admin/games/{$game->uid}/end")->assertSessionHas('success');
    expect($game->fresh())->status->toBe(Game::FINISHED)->result->toBe('*')
        // Ended games don't count in records.
        ->and($yaz->record())->toBe(['wins' => 0, 'losses' => 0, 'draws' => 0]);
    $this->actingAs(admin())->post("/admin/games/{$game->uid}/end")->assertSessionHas('error');

    // From the game's own page, back to the list; from the list, back to it as it was.
    $this->actingAs(admin())->from("/admin/games/{$game->uid}")->delete("/admin/games/{$game->uid}")->assertRedirect('/admin/games');
    $other = Game::create(['created_by' => $yaz->id, 'white_id' => $yaz->id, 'invited_id' => $andy->id]);
    $this->actingAs(admin())->from('/admin/games?status=waiting&page=2')->delete("/admin/games/{$other->uid}")->assertRedirect('/admin/games?status=waiting&page=2');
    expect(Game::count())->toBe(0);
    Event::assertDispatched(GameUpdated::class, fn (GameUpdated $event) => $event->broadcastWith()['deleted'] === true);
});

it('lists open reports, resolves and deletes them', function () {
    [$yaz, $andy] = User::factory()->count(2)->create();
    $report = Report::create(['reporter_id' => $yaz->id, 'reported_id' => $andy->id, 'reason' => 'harassment', 'reported_username' => $andy->username,
        'messages' => [['from' => $andy->username, 'body' => 'rude', 'at' => null]]]);

    $this->actingAs(admin())->get('/admin/reports')->assertInertia(fn (Assert $page) => $page
        ->component('Reports')
        ->has('reports.data', 1)
        ->where('reports.data.0.reported.id', $andy->id)
        ->where('reports.data.0.messages.0.body', 'rude')
        ->where('openReports', 1));

    $this->actingAs(admin())->patch("/admin/reports/{$report->id}", ['resolved' => true])->assertSessionHas('success');
    $this->actingAs(admin())->get('/admin/reports')->assertInertia(fn (Assert $page) => $page->has('reports.data', 0)->where('openReports', 0));
    $this->actingAs(admin())->get('/admin/reports?show=resolved')->assertInertia(fn (Assert $page) => $page->has('reports.data', 1));

    $this->actingAs(admin())->delete("/admin/reports/{$report->id}")->assertSessionHas('success');
    expect(Report::count())->toBe(0);
});

it('lists blocks and removes them', function () {
    [$yaz, $andy] = User::factory()->count(2)->create();
    $yaz->block($andy);
    $id = DB::table('blocks')->value('id');

    $this->actingAs(admin())->get('/admin/blocks?search='.$andy->username)->assertInertia(fn (Assert $page) => $page
        ->component('Blocks')
        ->where('blocks.data.0.blocker', $yaz->username)
        ->where('blocks.data.0.blocked', $andy->username));

    $this->actingAs(admin())->delete("/admin/blocks/{$id}")->assertSessionHas('success');
    expect($yaz->hasBlockWith($andy))->toBeFalse();
});

it('bans a player for good, keeping their email and username taken', function () {
    $this->withoutDefer();
    Event::fake([GameUpdated::class]);
    $cheat = User::factory()->create(['username' => 'cheat', 'email' => 'cheat@example.com', 'password' => 'secret-password']);
    [$yaz, $andy] = User::factory()->count(2)->create();
    $cheat->befriend($yaz);
    $cheat->createToken('phone');
    $active = Game::create(['created_by' => $yaz->id, 'white_id' => $yaz->id, 'black_id' => $cheat->id, 'status' => Game::ACTIVE]);
    $invite = Game::create(['created_by' => $cheat->id, 'white_id' => $cheat->id, 'invited_id' => $andy->id]);

    $this->actingAs(admin())->post("/admin/users/{$cheat->id}/ban", ['reason' => 'Cheating'])->assertSessionHas('success');

    expect($cheat->fresh())->isBanned()->toBeTrue()->ban_reason->toBe('Cheating')
        ->and($cheat->tokens()->count())->toBe(0)
        ->and($cheat->isFriendsWith($yaz))->toBeFalse()
        ->and($active->fresh())->status->toBe(Game::FINISHED)->result->toBe('1-0')->termination->toBe('resignation')
        ->and(Game::find($invite->id))->toBeNull();

    auth()->forgetGuards();
    $this->postJson('/api/v1/login', ['email' => 'cheat@example.com', 'password' => 'secret-password', 'device_name' => 'phone'])
        ->assertJsonValidationErrors(['email' => 'This account has been banned.']);
    // A wrong password doesn't give the ban away.
    $this->postJson('/api/v1/login', ['email' => 'cheat@example.com', 'password' => 'wrong-password', 'device_name' => 'phone'])
        ->assertJsonValidationErrors(['email' => __('auth.failed')]);
    $this->postJson('/api/v1/register', ['name' => 'Cheat', 'username' => 'cheat', 'email' => 'cheat@example.com', 'password' => 'another-password', 'device_name' => 'phone'])
        ->assertJsonValidationErrors(['username', 'email']);
    $this->actingAs($andy)->postJson('/api/v1/friends', ['username' => 'cheat'])->assertJsonValidationErrors('username');

    $this->actingAs(admin())->delete("/admin/users/{$cheat->id}/ban")->assertSessionHas('success');
    auth()->forgetGuards();
    $this->postJson('/api/v1/login', ['email' => 'cheat@example.com', 'password' => 'secret-password', 'device_name' => 'phone'])->assertOk();
});

it("doesn't ban admins", function () {
    $other = admin();

    $this->actingAs(admin())->post("/admin/users/{$other->id}/ban")->assertSessionHas('error');
    expect($other->fresh()->isBanned())->toBeFalse();
});
