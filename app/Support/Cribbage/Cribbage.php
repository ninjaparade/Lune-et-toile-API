<?php

namespace App\Support\Cribbage;

use Illuminate\Validation\ValidationException;

/**
 * Two-player cribbage, run entirely on the server because hands are hidden. The state is
 * a plain array stored on the game (seats are "white" and "black" so the game's existing
 * player columns, results and records carry over). Going is automatic: when a player
 * can't play, the turn passes without them having to say "Go". Hands are counted
 * automatically once pegging ends and the next hand is dealt straight away; the counts
 * stay in `last_round` for the app to show.
 */
class Cribbage
{
    public const TARGETS = [61, 121];

    public const DEFAULT_TARGET = 121;

    /**
     * @param  list<string>|null  $deck  a fixed deck for tests (dealt from the top)
     */
    public static function start(int $target, ?string $dealer = null, ?array $deck = null): array
    {
        $state = [
            'target' => $target,
            'dealer' => self::other($dealer ?? (random_int(0, 1) ? 'white' : 'black')),
            'round' => 0,
            'scores' => ['white' => 0, 'black' => 0],
            'winner' => null,
            'last_round' => null,
            'version' => 0,
        ];
        self::deal($state, $deck);

        return $state;
    }

    public static function other(string $seat): string
    {
        return $seat === 'white' ? 'black' : 'white';
    }

    /**
     * Seats that have something to do right now.
     *
     * @return list<string>
     */
    public static function waitingOn(array $state): array
    {
        return match ($state['phase']) {
            'discard' => array_values(array_filter(['white', 'black'], fn ($seat) => count($state['hands'][$seat]) === 6)),
            'pegging' => [$state['pegging']['turn']],
            default => [],
        };
    }

    /**
     * Put two cards in the crib.
     *
     * @param  list<string>  $cards
     */
    public static function discard(array &$state, string $seat, array $cards): void
    {
        self::ensure($state['phase'] === 'discard', 'Cards have already gone to the crib.');
        self::ensure(count($state['hands'][$seat]) === 6, "You've already sent your cards to the crib.");
        self::ensure(count($cards) === 2 && count(array_unique($cards)) === 2, 'Choose two cards for the crib.');
        self::ensure(! array_diff($cards, $state['hands'][$seat]), "That card isn't in your hand.");

        $state['hands'][$seat] = array_values(array_diff($state['hands'][$seat], $cards));
        $state['kept'][$seat] = $state['hands'][$seat];
        $state['crib'] = [...$state['crib'], ...$cards];
        $state['version']++;

        if (count($state['crib']) < 4) {
            return;
        }

        $state['starter'] = array_shift($state['deck']);
        $state['phase'] = 'pegging';
        $state['pegging'] = ['count' => 0, 'series' => [], 'turn' => self::other($state['dealer'])];

        if ($state['starter'][0] === 'J') {
            self::award($state, $state['dealer'], [['kind' => 'his_heels', 'cards' => [$state['starter']], 'points' => 2]]);
        }
    }

    /**
     * Play one card onto the count.
     */
    public static function play(array &$state, string $seat, string $card): void
    {
        self::ensure($state['phase'] === 'pegging', "It's not time to play cards.");
        self::ensure($state['pegging']['turn'] === $seat, "It's not your turn.");
        self::ensure(in_array($card, $state['hands'][$seat], true), "That card isn't in your hand.");
        self::ensure($state['pegging']['count'] + Scoring::value($card) <= 31, 'That card would take the count past 31.');

        $state['hands'][$seat] = array_values(array_diff($state['hands'][$seat], [$card]));
        $state['played'][$seat][] = $card;
        $state['pegging']['series'][] = ['seat' => $seat, 'card' => $card];
        $state['pegging']['count'] += Scoring::value($card);
        $state['version']++;

        self::award($state, $seat, Scoring::peg(array_column($state['pegging']['series'], 'card')));
        if ($state['phase'] === 'finished') {
            return;
        }

        $other = self::other($seat);
        if ($state['pegging']['count'] < 31) {
            if (self::canPlay($state, $other)) {
                $state['pegging']['turn'] = $other;

                return;
            }
            if (self::canPlay($state, $seat)) {
                $state['pegging']['turn'] = $seat; // the other player says "Go"

                return;
            }
            // Nobody can play: one for the go (or for the last card).
            $last = ! $state['hands'][$seat] && ! $state['hands'][$other];
            self::award($state, $seat, [['kind' => $last ? 'last_card' : 'go', 'cards' => [$card], 'points' => 1]]);
            if ($state['phase'] === 'finished') {
                return;
            }
        }

        // The count starts again, led by the player who didn't play last.
        $state['pegging']['count'] = 0;
        $state['pegging']['series'] = [];
        if ($state['hands'][$other]) {
            $state['pegging']['turn'] = $other;
        } elseif ($state['hands'][$seat]) {
            $state['pegging']['turn'] = $seat;
        } else {
            self::show($state);
        }
    }

    /**
     * What one player may see. Pass null for a view with no hand in it (broadcasts).
     */
    public static function view(array $state, ?string $seat): array
    {
        if (! isset($state['phase'])) {
            return ['target' => $state['target'], 'phase' => 'waiting']; // not dealt until accepted
        }

        return [
            'target' => $state['target'],
            'round' => $state['round'],
            'dealer' => $state['dealer'],
            'phase' => $state['phase'],
            'scores' => $state['scores'],
            'winner' => $state['winner'],
            'version' => $state['version'],
            'waiting_on' => self::waitingOn($state),
            'hand' => $seat ? $state['hands'][$seat] : null,
            'kept' => $seat ? $state['kept'][$seat] : null,
            'cards_left' => ['white' => count($state['hands']['white']), 'black' => count($state['hands']['black'])],
            'crib_count' => count($state['crib']),
            'starter' => $state['starter'],
            'pegging' => $state['pegging'],
            'played' => $state['played'],
            'log' => $state['log'],
            'last_round' => $state['last_round'],
        ];
    }

    /** @param  list<string>|null  $deck */
    private static function deal(array &$state, ?array $deck = null): void
    {
        $deck ??= collect(Scoring::deck())->shuffle()->all();
        $state['round']++;
        $state['dealer'] = self::other($state['dealer']);
        $state['phase'] = 'discard';
        // Alternate the deal, non-dealer first.
        $pone = self::other($state['dealer']);
        $state['hands'] = [$pone => [], $state['dealer'] => []];
        for ($i = 0; $i < 12; $i++) {
            $state['hands'][$i % 2 ? $state['dealer'] : $pone][] = array_shift($deck);
        }
        $state['deck'] = $deck;
        $state['kept'] = ['white' => [], 'black' => []];
        $state['played'] = ['white' => [], 'black' => []];
        $state['crib'] = [];
        $state['starter'] = null;
        $state['pegging'] = null;
        $state['log'] = [];
    }

    /** Count the hands (non-dealer, dealer, then crib) and deal the next one. */
    private static function show(array &$state): void
    {
        $dealer = $state['dealer'];
        $pone = self::other($dealer);
        $counts = [
            ['seat' => $pone, 'what' => 'hand', ...Scoring::hand($state['kept'][$pone], $state['starter'])],
            ['seat' => $dealer, 'what' => 'hand', ...Scoring::hand($state['kept'][$dealer], $state['starter'])],
            ['seat' => $dealer, 'what' => 'crib', ...Scoring::hand($state['crib'], $state['starter'], isCrib: true)],
        ];
        $cards = ['hand' => fn ($seat) => $state['kept'][$seat], 'crib' => fn () => $state['crib']];

        $state['last_round'] = [
            'round' => $state['round'],
            'dealer' => $dealer,
            'starter' => $state['starter'],
            'pegging' => $state['log'],
            'counts' => array_map(fn ($c) => [...$c, 'cards' => $cards[$c['what']]($c['seat'])], $counts),
        ];

        foreach ($counts as $count) {
            self::award($state, $count['seat'], $count['items'], log: false);
            if ($state['phase'] === 'finished') {
                return;
            }
        }

        self::deal($state);
    }

    /** @param  list<array{kind: string, cards: list<string>, points: int}>  $items */
    private static function award(array &$state, string $seat, array $items, bool $log = true): void
    {
        foreach ($items as $item) {
            if ($state['phase'] === 'finished') {
                return;
            }
            $state['scores'][$seat] = min($state['scores'][$seat] + $item['points'], $state['target']);
            if ($log) {
                $state['log'][] = ['seat' => $seat, ...$item];
            }
            if ($state['scores'][$seat] >= $state['target']) {
                $state['phase'] = 'finished';
                $state['winner'] = $seat;
            }
        }
    }

    private static function canPlay(array $state, string $seat): bool
    {
        foreach ($state['hands'][$seat] as $card) {
            if ($state['pegging']['count'] + Scoring::value($card) <= 31) {
                return true;
            }
        }

        return false;
    }

    private static function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['card' => $message]);
        }
    }
}
