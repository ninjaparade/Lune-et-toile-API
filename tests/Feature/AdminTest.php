<?php

use App\Enums\DatabaseBackupStatus;
use App\Models\DatabaseBackup;
use App\Models\User;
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
