<?php

namespace Database\Seeders;

use App\Models\Game;
use App\Models\User;
use App\Support\Cribbage\Cribbage;
use App\Support\Cribbage\Scoring;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * The App Review account and its fake opponents (chess and cribbage games), all flagged is_demo (can't be deleted,
 * friended by real players, or add/invite anyone). Safe to re-run: it resets their games.
 *
 *   DEMO_REVIEW_EMAIL=… DEMO_REVIEW_PASSWORD=… php artisan db:seed --class=DemoSeeder --force
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('etoile.demo.email');
        $password = config('etoile.demo.password') ?: Str::password(16, symbols: false);

        $review = $this->demo('demo_review', 'App Review', $email, $password);
        $celeste = $this->demo('demo_celeste', 'Céleste Moreau');
        $theo = $this->demo('demo_theo', 'Théo Laurent');
        $jules = $this->demo('demo_jules', 'Jules Navarro');
        $margaux = $this->demo('demo_margaux', 'Margaux Petit');

        // App Review may block or report the demo players; start clean each time.
        $review->blocked()->detach();
        foreach ([$celeste, $theo, $jules, $margaux] as $friend) {
            $friend->blocked()->detach();
        }

        foreach ([$celeste, $theo, $jules, $margaux] as $friend) {
            $review->befriend($friend);
        }

        Game::involving($review)->delete();

        // Their move, mid-game.
        $this->game($review, $celeste, 'e2e4 e7e5 g1f3 b8c6 f1c4 f8c5 c2c3 g8f6 d2d4 e5d4 c3d4 c5b4 b1c3 f6e4 e1g1 b4c3', 5);
        // Waiting on the opponents.
        $this->game($theo, $review, 'd2d4 d7d5 c2c4 e7e6 b1c3 g8f6 c1g5 f8e7', 90);
        $this->game($jules, $review, 'e2e4 c7c5 g1f3 d7d6 d2d4 c5d4 f3d4 g8f6 b1c3 a7a6', 300);
        // An invitation to accept, and a finished win.
        Game::create(['created_by' => $margaux->id, 'white_id' => $margaux->id, 'invited_id' => $review->id, 'status' => Game::WAITING, 'moves' => []]);
        $this->game($review, $jules, 'e2e4 e7e5 f1c4 b8c6 d1h5 g8f6 h5f7', 2000, '1-0', 'checkmate');

        $this->cribbage($review, $celeste, $theo, $jules, $margaux);

        $this->command?->info("App Review login: {$email} / ".(config('etoile.demo.password') ? '(DEMO_REVIEW_PASSWORD)' : $password));
    }

    /**
     * Cribbage games for the same accounts: one to discard, one mid-pegging, one waiting on the
     * opponent, an invitation and a finished win. Dealt by the real engine, so every hand is legal.
     */
    private function cribbage(User $review, User $celeste, User $theo, User $jules, User $margaux): void
    {
        // Your turn: choose two for the crib.
        $this->cribbageGame($review, $celeste, Cribbage::start(121), 3);

        // Your turn mid-pegging: both have discarded, play until it's your card.
        $state = Cribbage::start(121, dealer: 'black');
        $this->discardBoth($state);
        for ($i = 0; $i < 8 && $state['phase'] === 'pegging' && $state['pegging']['turn'] !== 'white'; $i++) {
            $this->playFirst($state, 'black');
        }
        $pegging = $this->cribbageGame($review, $theo, $state, 20);
        // A short conversation, so App Review sees chat (and can report it).
        foreach ([[$theo, 'Morning! Your crib this time, go easy on me'], [$review, 'No promises. That cut was kind to you though'], [$theo, 'Fair. Good luck with the pegging']] as [$author, $body]) {
            $pegging->messages()->create(['user_id' => $author->id, 'body' => $body]);
        }

        // Waiting on Jules: you've discarded, Jules hasn't.
        $state = Cribbage::start(61);
        Cribbage::discard($state, 'black', array_slice($state['hands']['black'], 0, 2));
        $this->cribbageGame($jules, $review, $state, 150);

        // An invitation to a short game.
        Game::create(['type' => Game::CRIBBAGE, 'state' => ['target' => 61], 'created_by' => $margaux->id,
            'white_id' => $margaux->id, 'invited_id' => $review->id, 'status' => Game::WAITING, 'moves' => []]);

        // A finished game you won.
        do {
            $state = Cribbage::start(61);
            while ($state['phase'] !== 'finished') {
                $state['phase'] === 'discard' ? $this->discardBoth($state) : $this->playFirst($state, $state['pegging']['turn']);
            }
        } while ($state['winner'] !== 'white');
        $this->cribbageGame($review, $celeste, $state, 2500, '1-0');
    }

    private function discardBoth(array &$state): void
    {
        foreach (Cribbage::waitingOn($state) as $seat) {
            Cribbage::discard($state, $seat, array_slice($state['hands'][$seat], 0, 2));
        }
    }

    private function playFirst(array &$state, string $seat): void
    {
        $card = collect($state['hands'][$seat])->first(fn (string $c) => $state['pegging']['count'] + Scoring::value($c) <= 31);
        Cribbage::play($state, $seat, $card);
    }

    private function cribbageGame(User $white, User $black, array $state, int $minutesAgo, ?string $result = null): Game
    {
        $game = Game::create([
            'type' => Game::CRIBBAGE, 'state' => $state, 'moves' => [],
            'created_by' => $white->id, 'white_id' => $white->id, 'black_id' => $black->id,
            'status' => $result ? Game::FINISHED : Game::ACTIVE,
            'result' => $result, 'termination' => $result ? 'points' : null,
        ]);
        $game->forceFill(['updated_at' => now()->subMinutes($minutesAgo)])->saveQuietly();

        return $game;
    }

    private function demo(string $username, string $name, ?string $email = null, ?string $password = null): User
    {
        $user = User::firstOrNew(['username' => $username]);
        $user->forceFill([
            'name' => $name,
            'email' => $email ?? "{$username}@demo.invalid",
            'password' => $password ?? Str::password(32),
            'is_demo' => true,
            'chat_enabled' => true,
        ])->save();

        return $user;
    }

    private function game(User $white, User $black, string $moves, int $minutesAgo, ?string $result = null, ?string $termination = null): void
    {
        $game = Game::create([
            'created_by' => $white->id, 'white_id' => $white->id, 'black_id' => $black->id,
            'status' => $result ? Game::FINISHED : Game::ACTIVE, 'moves' => explode(' ', $moves),
            'result' => $result, 'termination' => $termination,
        ]);
        $game->forceFill(['updated_at' => now()->subMinutes($minutesAgo)])->saveQuietly();
    }
}
