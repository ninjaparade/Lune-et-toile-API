<?php

use App\Support\Cribbage\Cribbage;
use App\Support\Cribbage\DiscardAdvisor;
use App\Support\Cribbage\Scoring;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

/**
 * A second, independent hand scorer (counting by rank instead of listing combinations),
 * used to check Scoring::hand on many random hands.
 *
 * @param  list<string>  $hand
 */
function referenceHandScore(array $hand, string $starter, bool $isCrib): int
{
    $all = [...$hand, $starter];
    $values = array_map(Scoring::value(...), $all);

    // Fifteens by subset-sum counting.
    $ways = array_fill(0, 16, 0);
    $ways[0] = 1;
    foreach ($values as $value) {
        for ($sum = 15; $sum >= $value; $sum--) {
            $ways[$sum] += $ways[$sum - $value];
        }
    }
    $points = $ways[15] * 2;

    $counts = array_count_values(array_map(Scoring::rank(...), $all));
    foreach ($counts as $count) {
        $points += $count * ($count - 1); // C(n,2) pairs × 2 points
    }

    // Runs: each maximal stretch of 3+ ranks scores its length × the ways to pick it.
    $rank = 1;
    while ($rank <= 13) {
        $length = 0;
        $multiplier = 1;
        while (isset($counts[$rank + $length])) {
            $multiplier *= $counts[$rank + $length];
            $length++;
        }
        if ($length >= 3) {
            $points += $length * $multiplier;
        }
        $rank += max($length, 1);
    }

    $suits = array_unique(array_map(Scoring::suit(...), $hand));
    if (count($suits) === 1) {
        if (Scoring::suit($starter) === $suits[0]) {
            $points += 5;
        } elseif (! $isCrib) {
            $points += 4;
        }
    }

    foreach ($hand as $card) {
        if (Scoring::rank($card) === 11 && Scoring::suit($card) === Scoring::suit($starter)) {
            $points++;
        }
    }

    return $points;
}

it('agrees with an independent scorer on thousands of random hands', function () {
    mt_srand(20261227);
    $deck = Scoring::deck();
    foreach (range(1, 5000) as $i) {
        $cards = array_map(fn ($k) => $deck[$k], (array) array_rand($deck, 5));
        shuffle($cards);
        [$starter, $hand] = [array_pop($cards), $cards];
        $isCrib = $i % 2 === 0;

        expect(Scoring::hand($hand, $starter, $isCrib)['total'])
            ->toBe(referenceHandScore($hand, $starter, $isCrib), implode(' ', $hand)." + $starter".($isCrib ? ' (crib)' : ''));
    }
});

it('scores the classic hands correctly', function (array $hand, string $starter, int $points, bool $isCrib = false) {
    expect(Scoring::hand($hand, $starter, $isCrib)['total'])->toBe($points);
})->with([
    'nothing at all' => [['2C', '4D', '6H', '8S'], 'TC', 0],
    'perfect 29' => [['5H', '5D', '5C', 'JS'], '5S', 29],
    '28: four fives, starter a ten' => [['5H', '5D', '5C', '5S'], 'TD', 28],
    'double double run 7-8-9' => [['7H', '7D', '8C', '8S'], '9D', 24],
    'triple run 3-4-5' => [['3H', '3D', '3C', '4S'], '5D', 21],
    'five-card flush in the crib' => [['2H', '4H', '8H', 'QH'], 'KH', 5, true],
    'run of five' => [['AC', '2D', '3H', '4S'], '5C', 7],
    'nobs only' => [['JH', '2C', '4D', '8S'], 'KH', 1],
]);

it('keeps every rule over hundreds of random games', function () {
    foreach (range(1, 200) as $game) {
        $state = Cribbage::start(121);
        $earned = ['white' => 0, 'black' => 0];
        $actions = 0;

        while ($state['phase'] !== 'finished' && $actions++ < 5000) {
            // Every card is in exactly one place.
            $places = [...$state['deck'], ...$state['crib'], ...$state['hands']['white'], ...$state['hands']['black'],
                ...$state['played']['white'], ...$state['played']['black'], ...array_filter([$state['starter']])];
            expect(count($places))->toBe(52)->and(count(array_unique($places)))->toBe(52);

            $seat = Cribbage::waitingOn($state)[0];
            $before = $state['scores'];
            $round = $state['round'];
            if ($state['phase'] === 'discard') {
                $hand = $state['hands'][$seat];
                shuffle($hand);
                Cribbage::discard($state, $seat, array_slice($hand, 0, 2));
            } else {
                expect($state['pegging']['count'])->toBeLessThan(31);
                $playable = array_values(array_filter($state['hands'][$seat],
                    fn ($c) => $state['pegging']['count'] + Scoring::value($c) <= 31));
                expect($playable)->not->toBeEmpty(); // the engine never asks someone who can't play
                Cribbage::play($state, $seat, $playable[array_rand($playable)]);
                if ($state['phase'] === 'pegging') {
                    expect($state['pegging']['count'])->toBeLessThanOrEqual(31);
                }
            }

            foreach (['white', 'black'] as $s) {
                expect($state['scores'][$s])->toBeGreaterThanOrEqual($before[$s]); // scores never go down
            }
            if ($state['round'] !== $round && $state['last_round']) {
                // A finished hand: each player played exactly their four kept cards.
                foreach ($state['last_round']['counts'] as $count) {
                    expect(count($count['cards']))->toBe(4)
                        ->and($count['total'])->toBe(referenceHandScore($count['cards'], $state['last_round']['starter'], $count['what'] === 'crib'));
                }
            }
        }

        expect($state['phase'])->toBe('finished')
            ->and($state['scores'][$state['winner']])->toBe(121)
            ->and($state['scores'][Cribbage::other($state['winner'])])->toBeLessThan(121);
    }
});

it('counts the same with the fast scorer as with the full breakdown', function () {
    mt_srand(1227);
    $deck = Scoring::deck();
    foreach (range(1, 5000) as $i) {
        $cards = array_map(fn ($k) => $deck[$k], (array) array_rand($deck, 5));
        shuffle($cards);
        [$starter, $hand] = [array_pop($cards), $cards];

        expect(Scoring::total($hand, $starter, $i % 2 === 0))->toBe(Scoring::hand($hand, $starter, $i % 2 === 0)['total']);
    }
});

it('advises keeping the obvious hand', function () {
    // Keeping 5-5-5-J is worth far more than anything else, whoever deals.
    $advice = DiscardAdvisor::rank(['5H', '5D', '5C', 'JS', '2C', '9D'], isDealer: false);

    expect($advice)->toHaveCount(15)
        ->and($advice[0]['discard'])->toEqualCanonicalizing(['2C', '9D'])
        ->and($advice[0]['hand'])->toBeGreaterThan(14);
});

it('gives the non-dealer a reason not to feed the crib', function () {
    // Two fives in the crib are a gift; the dealer should throw them, the non-dealer shouldn't.
    $six = ['5H', '5D', 'KC', 'QS', '9H', '8D'];
    $asDealer = DiscardAdvisor::rank($six, isDealer: true);
    $asPone = DiscardAdvisor::rank($six, isDealer: false);
    $fives = fn (array $option) => count(array_intersect($option['discard'], ['5H', '5D'])) === 2;

    expect(collect($asDealer)->firstWhere(fn ($o) => $fives($o))['crib'])->toBeGreaterThan(6)
        ->and($fives($asPone[0]))->toBeFalse();
});

it('gives the same advice every time and answers quickly', function () {
    $six = ['3H', '4D', '6C', '7S', 'TH', 'KD'];
    $started = microtime(true);
    $first = DiscardAdvisor::rank($six, isDealer: true);
    $elapsed = microtime(true) - $started;

    expect(DiscardAdvisor::rank(array_reverse($six), isDealer: true))->toEqualCanonicalizing($first)
        ->and($elapsed)->toBeLessThan(1.0);
});

it('keeps stats that add up to every point scored', function () {
    foreach (range(1, 50) as $game) {
        $state = Cribbage::start(121);
        while ($state['phase'] !== 'finished') {
            $seat = Cribbage::waitingOn($state)[0];
            if ($state['phase'] === 'discard') {
                Cribbage::discard($state, $seat, array_slice($state['hands'][$seat], 0, 2));
            } else {
                $playable = array_values(array_filter($state['hands'][$seat], fn ($c) => $state['pegging']['count'] + Scoring::value($c) <= 31));
                Cribbage::play($state, $seat, $playable[0]);
            }
            if ($state['phase'] !== 'finished') {
                foreach (['white', 'black'] as $s) {
                    $stats = $state['stats'][$s];
                    // Before anyone wins, nothing is capped, so the stats equal the score.
                    expect($stats['hand_points'] + $stats['crib_points'] + $stats['pegging_points'])->toBe($state['scores'][$s]);
                }
            }
        }
    }
});

/** Play a whole hand by playing the first legal card each time. */
function pegOut(array &$state): void
{
    foreach (['white', 'black'] as $seat) {
        if (count($state['hands'][$seat]) === 6) {
            Cribbage::discard($state, $seat, array_slice($state['hands'][$seat], 0, 2));
        }
    }
    while ($state['phase'] === 'pegging') {
        $seat = Cribbage::waitingOn($state)[0];
        $playable = array_values(array_filter($state['hands'][$seat], fn ($c) => $state['pegging']['count'] + Scoring::value($c) <= 31));
        Cribbage::play($state, $seat, $playable[0]);
    }
}

it('waits for both players to count by hand, and refuses an overcount', function () {
    $state = Cribbage::start(121, dealer: 'white', manual: ['white' => true, 'black' => true]);
    pegOut($state);
    if ($state['phase'] === 'finished') {
        return; // won in the pegging, nothing to count
    }

    expect($state['phase'])->toBe('count')
        ->and(Cribbage::waitingOn($state))->toEqualCanonicalizing(['white', 'black'])
        ->and(Cribbage::view($state, 'white')['crib'])->toHaveCount(4); // the crib is turned over

    $actual = collect($state['counts'])->keyBy(fn ($c) => "{$c['seat']}.{$c['what']}");
    $poneHand = $actual['black.hand']['total'];

    expect(fn () => Cribbage::claim($state, 'black', $poneHand + 1))->toThrow(ValidationException::class);
    expect(fn () => Cribbage::claim($state, 'white', $actual['white.hand']['total']))->toThrow(ValidationException::class); // dealer forgot the crib

    $before = $state['scores'];
    // The non-dealer undercounts by one (if they can): that point is simply lost, no muggins.
    $claimed = max($poneHand - 1, 0);
    Cribbage::claim($state, 'black', $claimed);
    expect(Cribbage::waitingOn($state))->toBe(['white'])
        ->and(fn () => Cribbage::claim($state, 'black', $claimed))->toThrow(ValidationException::class);

    Cribbage::claim($state, 'white', $actual['white.hand']['total'], $actual['white.crib']['total']);

    expect($state['scores']['black'])->toBe(min($before['black'] + $claimed, 121))
        ->and($state['scores']['white'])->toBe(min($before['white'] + $actual['white.hand']['total'] + $actual['white.crib']['total'], 121))
        ->and($state['last_round']['counts'][0])->toMatchArray(['seat' => 'black', 'total' => $poneHand, 'claimed' => $claimed])
        ->and(Cribbage::view($state, 'white'))->not->toHaveKey('counts');
});

it('plays whole games with manual counting', function () {
    foreach (range(1, 40) as $game) {
        $state = Cribbage::start(61, manual: ['white' => true, 'black' => true]);
        while ($state['phase'] !== 'finished') {
            pegOut($state);
            if ($state['phase'] === 'count') {
                $actual = collect($state['counts'])->keyBy(fn ($c) => "{$c['seat']}.{$c['what']}");
                $dealer = $state['dealer'];
                Cribbage::claim($state, Cribbage::other($dealer), $actual[Cribbage::other($dealer).'.hand']['total']);
                if ($state['phase'] === 'count') {
                    Cribbage::claim($state, $dealer, $actual["$dealer.hand"]['total'], $actual["$dealer.crib"]['total']);
                }
            }
        }
        expect($state['scores'][$state['winner']])->toBe(61);
    }
});

it('does not score or record the counts after the game is won', function () {
    do {
        $state = Cribbage::start(61, dealer: 'white', manual: ['white' => true, 'black' => true]);
        pegOut($state);
        $counts = collect($state['counts'] ?? [])->keyBy(fn ($c) => "{$c['seat']}.{$c['what']}");
    } while ($state['phase'] !== 'count' || $counts['black.hand']['total'] === 0);

    // The non-dealer counts first and goes out.
    $state['scores'] = ['white' => 0, 'black' => 60];
    $dealerStats = $state['stats']['white'];
    Cribbage::claim($state, 'black', $counts['black.hand']['total']);
    Cribbage::claim($state, 'white', $counts['white.hand']['total'], $counts['white.crib']['total']);

    expect($state['winner'])->toBe('black')
        ->and($state['scores']['white'])->toBe(0)
        ->and(array_column($state['last_round']['counts'], 'scored'))->toBe([true, false, false])
        ->and($state['stats']['white'])->toBe($dealerStats)
        ->and(Cribbage::view($state, 'white')['last_round']['counts'][1]['scored'])->toBeFalse();
});
