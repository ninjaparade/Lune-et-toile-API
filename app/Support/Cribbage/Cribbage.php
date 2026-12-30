<?php

namespace App\Support\Cribbage;

use Illuminate\Validation\ValidationException;

/**
 * Two-player cribbage, run entirely on the server because hands are hidden. The state is
 * a plain array stored on the game (seats are "white" and "black" so the game's existing
 * player columns, results and records carry over). Going is automatic: when a player
 * can't play, the turn passes without them having to say "Go". Hands are counted
 * automatically once pegging ends and the next hand is dealt straight away; the counts
 * stay in `last_round` for the app to show. A player who counts by hand (their own account
 * setting, kept per seat in `manual`) is asked for their count first.
 */
class Cribbage
{
    public const TARGETS = [61, 121];

    public const DEFAULT_TARGET = 121;

    /** Running totals per seat, for players' stats. */
    public const NO_STATS = ['hands' => 0, 'hand_points' => 0, 'best_hand' => 0, 'cribs' => 0, 'crib_points' => 0, 'pegging_points' => 0];

    /**
     * @param  list<string>|null  $deck  a fixed deck for tests (dealt from the top)
     */
    /**
     * @param  array{white: bool, black: bool}|null  $manual  which seats count their own hands
     */
    public static function start(int $target, ?string $dealer = null, ?array $deck = null, ?array $manual = null): array
    {
        $state = [
            'target' => $target,
            'manual' => $manual ?? ['white' => false, 'black' => false],
            'dealer' => self::other($dealer ?? (random_int(0, 1) ? 'white' : 'black')),
            'round' => 0,
            'scores' => ['white' => 0, 'black' => 0],
            'winner' => null,
            'last_round' => null,
            'version' => 0,
            'stats' => ['white' => self::NO_STATS, 'black' => self::NO_STATS],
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
            'count' => array_values(array_diff(['white', 'black'], array_keys($state['claims']))),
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

        $lastRound = $state['last_round'];
        foreach ($lastRound['counts'] ?? [] as $i => $count) {
            $lastRound['counts'][$i]['cards'] = Scoring::sorted($count['cards']);
        }

        return [
            'target' => $state['target'],
            // Whether this player counts their own hands.
            'manual_count' => $seat ? self::isManual($state, $seat) : false,
            'round' => $state['round'],
            'dealer' => $state['dealer'],
            'phase' => $state['phase'],
            'scores' => $state['scores'],
            'winner' => $state['winner'],
            'version' => $state['version'],
            'waiting_on' => self::waitingOn($state),
            // Hands are shown ace to king; cards on the count stay in the order they were played.
            'hand' => $seat ? Scoring::sorted($state['hands'][$seat]) : null,
            'kept' => $seat ? Scoring::sorted($state['kept'][$seat]) : null,
            'cards_left' => ['white' => count($state['hands']['white']), 'black' => count($state['hands']['black'])],
            'crib_count' => count($state['crib']),
            'starter' => $state['starter'],
            'pegging' => $state['pegging'],
            'played' => $state['played'],
            'log' => $state['log'],
            'last_round' => $lastRound,
            // While counting by hand, the crib is turned over and players see who has counted.
            ...($state['phase'] === 'count' ? ['crib' => Scoring::sorted($state['crib']), 'counted' => array_keys($state['claims'])] : []),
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

    public static function isManual(array $state, string $seat): bool
    {
        // Games started before the per-player setting kept one flag for both seats.
        return (bool) ($state['manual'][$seat] ?? $state['manual_count'] ?? false);
    }

    /**
     * Pegging is over. Hands of players who count automatically are counted for them; anyone
     * who counts by hand is asked for their count before the hand is scored.
     */
    private static function show(array &$state): void
    {
        $state['counts'] = self::counts($state);
        $manual = array_values(array_filter(['white', 'black'], fn (string $seat) => self::isManual($state, $seat)));
        if (! $manual) {
            self::settle($state);

            return;
        }

        $state['phase'] = 'count';
        $state['claims'] = [];
        foreach (['white', 'black'] as $seat) {
            if (! in_array($seat, $manual, true)) {
                $state['claims'][$seat] = self::fullCount($state, $seat);
            }
        }
    }

    /** @return array{hand: int, crib: int|null} */
    private static function fullCount(array $state, string $seat): array
    {
        $claim = ['hand' => 0, 'crib' => null];
        foreach ($state['counts'] as $count) {
            if ($count['seat'] === $seat) {
                $claim[$count['what']] = $count['total'];
            }
        }

        return $claim;
    }

    /**
     * While counting by hand: what this player's hand (and crib, for the dealer) is worth,
     * with the breakdown, for the Hint button.
     *
     * @return array{hand: array, crib: array|null}
     */
    public static function hint(array $state, string $seat): array
    {
        self::ensure($state['phase'] === 'count' && isset($state['counts']), "It's not time to count.");
        $hint = ['hand' => null, 'crib' => null];
        foreach ($state['counts'] as $count) {
            if ($count['seat'] === $seat) {
                $hint[$count['what']] = ['total' => $count['total'], 'items' => $count['items']];
            }
        }

        return $hint;
    }

    /**
     * Manual counting: what a player says their hand (and, for the dealer, the crib) is
     * worth. Claiming more than it's worth is refused; points left uncounted are lost.
     */
    public static function claim(array &$state, string $seat, int $hand, ?int $crib = null): void
    {
        self::ensure($state['phase'] === 'count', "It's not time to count.");
        self::ensure(! isset($state['claims'][$seat]), "You've already counted.");
        $isDealer = $state['dealer'] === $seat;
        self::ensure(! $isDealer || $crib !== null, 'Count your crib too.');

        foreach ($state['counts'] as $count) {
            if ($count['seat'] !== $seat) {
                continue;
            }
            $claimed = $count['what'] === 'crib' ? $crib : $hand;
            self::ensure($claimed >= 0 && $claimed <= $count['total'], "That's more than your {$count['what']} is worth. Count again.");
        }

        $state['claims'][$seat] = ['hand' => $hand, 'crib' => $isDealer ? $crib : null];
        $state['version']++;

        if (count($state['claims']) === 2) {
            self::settle($state);
        }
    }

    /**
     * Score the counted hands in order (non-dealer first, so they can win before the
     * dealer counts), then deal the next hand.
     *
     * @return list<array{seat: string, what: string, items: list<array>, total: int, cards: list<string>}>
     */
    private static function counts(array $state): array
    {
        $dealer = $state['dealer'];
        $pone = self::other($dealer);

        return [
            ['seat' => $pone, 'what' => 'hand', ...Scoring::hand($state['kept'][$pone], $state['starter']), 'cards' => $state['kept'][$pone]],
            ['seat' => $dealer, 'what' => 'hand', ...Scoring::hand($state['kept'][$dealer], $state['starter']), 'cards' => $state['kept'][$dealer]],
            ['seat' => $dealer, 'what' => 'crib', ...Scoring::hand($state['crib'], $state['starter'], isCrib: true), 'cards' => $state['crib']],
        ];
    }

    private static function settle(array &$state): void
    {
        $counts = $state['counts'];
        $claims = $state['claims'] ?? null;
        foreach ($counts as $i => $count) {
            // With manual counting a player scores what they counted, which may be less.
            $counts[$i]['claimed'] = $claims ? $claims[$count['seat']][$count['what']] : $count['total'];
        }

        unset($state['counts'], $state['claims']);

        foreach ($counts as $i => $count) {
            // Once someone reaches the target the game is over: later counts aren't scored or recorded.
            $counts[$i]['scored'] = $state['phase'] !== 'finished';
            if (! $counts[$i]['scored']) {
                continue;
            }
            self::record($state, $count['seat'], $count['what'], $count['claimed']);
            // Counted by hand: one "counted" item. Counted for the player: the full breakdown.
            $items = $claims && self::isManual($state, $count['seat'])
                ? [['kind' => 'counted', 'cards' => $count['cards'], 'points' => $count['claimed']]]
                : $count['items'];
            self::award($state, $count['seat'], $items, log: false);
        }

        $state['last_round'] = [
            'round' => $state['round'],
            'dealer' => $state['dealer'],
            'starter' => $state['starter'],
            'pegging' => $state['log'],
            'counts' => $counts,
        ];

        if ($state['phase'] !== 'finished') {
            self::deal($state);
        }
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
                $state['stats'][$seat] ??= self::NO_STATS;
                $state['stats'][$seat]['pegging_points'] += $item['points'];
            }
            if ($state['scores'][$seat] >= $state['target']) {
                $state['phase'] = 'finished';
                $state['winner'] = $seat;
            }
        }
    }

    /** Add a counted hand or crib to the seat's running stats. */
    private static function record(array &$state, string $seat, string $what, int $points): void
    {
        $stats = $state['stats'][$seat] ?? self::NO_STATS;
        if ($what === 'crib') {
            $stats['cribs']++;
            $stats['crib_points'] += $points;
        } else {
            $stats['hands']++;
            $stats['hand_points'] += $points;
            $stats['best_hand'] = max($stats['best_hand'], $points);
        }
        $state['stats'][$seat] = $stats;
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
