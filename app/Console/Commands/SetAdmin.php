<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('users:admin {username : The player\'s username} {--off : Remove admin access again}')]
#[Description('Let a player sign in to /admin (or take it away)')]
class SetAdmin extends Command
{
    public function handle(): int
    {
        $user = User::where('username', $this->argument('username'))->first();
        if (! $user) {
            $this->error('No player with that username.');

            return self::FAILURE;
        }

        $user->forceFill(['is_admin' => ! $this->option('off')])->save();
        $this->info("@{$user->username} ".($user->is_admin ? 'can now sign in to /admin.' : 'can no longer sign in to /admin.'));

        return self::SUCCESS;
    }
}
