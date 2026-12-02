<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('users:chat {username : The player\'s username} {--off : Turn chat off again}')]
#[Description('Turn in-game chat on (or off) for one player; both players need it')]
class SetChat extends Command
{
    public function handle(): int
    {
        $user = User::where('username', $this->argument('username'))->first();
        if (! $user) {
            $this->error('No player with that username.');

            return self::FAILURE;
        }

        $user->forceFill(['chat_enabled' => ! $this->option('off')])->save();
        $this->info("@{$user->username} ".($user->chat_enabled ? 'can now chat.' : 'can no longer chat.'));

        return self::SUCCESS;
    }
}
