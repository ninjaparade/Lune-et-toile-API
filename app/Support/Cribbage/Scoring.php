<?php

namespace App\Support\Cribbage;

/**
 * Cribbage scoring. Cards are two-character strings: rank (A23456789TJQK) + suit (SHDC),
 * e.g. "5H", "TD", "JS". Every score comes back as a list of items so the app can show
 * the breakdown ("Fifteen for 2", "Run of 3", …).
 */
class Scoring
{
    public const RANKS = 'A23456789TJQK';

    public const SUITS = 'SHDC';

    public static function rank(string $card): int
    {
        return strpos(self::RANKS, $card[0]) + 1;
    }

    /** Counting value: A = 1, face cards = 10. */
    public static function value(string $card): int
    {
        return min(self::rank($card), 10);
    }

    public static function suit(string $card): string
    {
        return $card[1];
    }

    /** Suit order for showing cards: spades, hearts, diamonds, clubs. */
    public const DISPLAY_SUITS = 'SHDC';

    /**
     * Cards in display order: ace to king, and the same rank by suit (spades, hearts, diamonds, clubs).
     *
     * @param  list<string>  $cards
     * @return list<string>
     */
    public static function sorted(array $cards): array
    {
        usort($cards, fn (string $a, string $b) => [self::rank($a), strpos(self::DISPLAY_SUITS, $a[1])]
            <=> [self::rank($b), strpos(self::DISPLAY_SUITS, $b[1])]);

        return $cards;
    }

    /** @return list<string> */
    public static function deck(): array
    {
        $deck = [];
        foreach (str_split(self::SUITS) as $suit) {
            foreach (str_split(self::RANKS) as $rank) {
                $deck[] = $rank.$suit;
            }
        }

        return $deck;
    }

    /**
     * Score a four-card hand (or the crib) with the starter.
     *
     * @param  list<string>  $hand
     * @return array{items: list<array{kind: string, cards: list<string>, points: int}>, total: int}
     */
    public static function hand(array $hand, string $starter, bool $isCrib = false): array
    {
        $all = [...$hand, $starter];
        $items = [];

        // Fifteens: every combination of two or more cards adding to 15.
        $n = count($all);
        for ($mask = 1; $mask < (1 << $n); $mask++) {
            $cards = [];
            foreach ($all as $i => $card) {
                if ($mask & (1 << $i)) {
                    $cards[] = $card;
                }
            }
            if (count($cards) >= 2 && array_sum(array_map(self::value(...), $cards)) === 15) {
                $items[] = ['kind' => 'fifteen', 'cards' => $cards, 'points' => 2];
            }
        }

        // Pairs: every two cards of the same rank.
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                if ($all[$i][0] === $all[$j][0]) {
                    $items[] = ['kind' => 'pair', 'cards' => [$all[$i], $all[$j]], 'points' => 2];
                }
            }
        }

        array_push($items, ...self::runs($all));

        // Flush: four in the hand (five with the starter); the crib only counts five.
        $suits = array_unique(array_map(self::suit(...), $hand));
        if (count($suits) === 1) {
            $withStarter = self::suit($starter) === $hand[0][1];
            if ($withStarter) {
                $items[] = ['kind' => 'flush', 'cards' => $all, 'points' => 5];
            } elseif (! $isCrib) {
                $items[] = ['kind' => 'flush', 'cards' => $hand, 'points' => 4];
            }
        }

        // Nobs: the jack of the starter's suit.
        foreach ($hand as $card) {
            if ($card[0] === 'J' && self::suit($card) === self::suit($starter)) {
                $items[] = ['kind' => 'nobs', 'cards' => [$card], 'points' => 1];
            }
        }

        return ['items' => $items, 'total' => array_sum(array_column($items, 'points'))];
    }

    /**
     * Just the points for a hand, counted by rank instead of by listing combinations. Much
     * faster than hand(), for the discard advice; tests check the two always agree.
     *
     * @param  list<string>  $hand
     */
    public static function total(array $hand, string $starter, bool $isCrib = false): int
    {
        $all = [...$hand, $starter];

        $ways = [1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];
        $counts = [];
        foreach ($all as $card) {
            $value = self::value($card);
            for ($sum = 15; $sum >= $value; $sum--) {
                $ways[$sum] += $ways[$sum - $value];
            }
            $rank = self::rank($card);
            $counts[$rank] = ($counts[$rank] ?? 0) + 1;
        }
        $points = $ways[15] * 2;

        foreach ($counts as $count) {
            $points += $count * ($count - 1);
        }

        for ($rank = 1; $rank <= 13;) {
            $length = 0;
            $ways = 1;
            while (isset($counts[$rank + $length])) {
                $ways *= $counts[$rank + $length];
                $length++;
            }
            if ($length >= 3) {
                $points += $length * $ways;
            }
            $rank += max($length, 1);
        }

        $suit = $hand[0][1];
        if ($hand[1][1] === $suit && $hand[2][1] === $suit && $hand[3][1] === $suit) {
            if ($starter[1] === $suit) {
                $points += 5;
            } elseif (! $isCrib) {
                $points += 4;
            }
        }

        foreach ($hand as $card) {
            if ($card[0] === 'J' && $card[1] === $starter[1]) {
                $points++;
            }
        }

        return $points;
    }

    /**
     * Longest runs (3+ consecutive ranks), counting each combination when ranks repeat
     * (a double run of three is two runs).
     *
     * @param  list<string>  $cards
     * @return list<array{kind: string, cards: list<string>, points: int}>
     */
    private static function runs(array $cards): array
    {
        $byRank = [];
        foreach ($cards as $card) {
            $byRank[self::rank($card)][] = $card;
        }

        $items = [];
        $rank = 1;
        while ($rank <= 13) {
            $end = $rank;
            while (isset($byRank[$end])) {
                $end++;
            }
            $length = $end - $rank;
            if ($length >= 3) {
                $combos = [[]];
                for ($r = $rank; $r < $end; $r++) {
                    $next = [];
                    foreach ($combos as $combo) {
                        foreach ($byRank[$r] as $card) {
                            $next[] = [...$combo, $card];
                        }
                    }
                    $combos = $next;
                }
                foreach ($combos as $combo) {
                    $items[] = ['kind' => 'run', 'cards' => $combo, 'points' => $length];
                }
            }
            $rank = max($end, $rank + 1);
        }

        return $items;
    }

    /**
     * Points for the card just played during pegging, given the cards played since the
     * count last reset (the new card last).
     *
     * @param  list<string>  $series
     * @return list<array{kind: string, cards: list<string>, points: int}>
     */
    public static function peg(array $series): array
    {
        $items = [];
        $count = array_sum(array_map(self::value(...), $series));
        $last = $series[count($series) - 1];

        if ($count === 15) {
            $items[] = ['kind' => 'fifteen', 'cards' => [$last], 'points' => 2];
        } elseif ($count === 31) {
            $items[] = ['kind' => 'thirty_one', 'cards' => [$last], 'points' => 2];
        }

        // Pairs: 2 / 6 / 12 for two, three or four of a kind in a row.
        $same = 1;
        for ($i = count($series) - 2; $i >= 0 && $series[$i][0] === $last[0]; $i--) {
            $same++;
        }
        if ($same >= 2) {
            $items[] = ['kind' => [2 => 'pair', 3 => 'pair_royal', 4 => 'double_pair_royal'][$same],
                'cards' => array_slice($series, -$same), 'points' => [2 => 2, 3 => 6, 4 => 12][$same]];
        }

        // Runs: the longest tail of 3+ cards that forms a sequence in any order.
        for ($length = count($series); $length >= 3; $length--) {
            $tail = array_slice($series, -$length);
            $ranks = array_map(self::rank(...), $tail);
            if (count(array_unique($ranks)) === $length && max($ranks) - min($ranks) === $length - 1) {
                $items[] = ['kind' => 'run', 'cards' => $tail, 'points' => $length];
                break;
            }
        }

        return $items;
    }
}
