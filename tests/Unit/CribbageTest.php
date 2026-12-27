<?php

use App\Support\Cribbage\Cribbage;
use App\Support\Cribbage\Scoring;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

it('scores the best hand in cribbage at 29', function () {
    expect(Scoring::hand(['5H', '5D', '5C', 'JS'], '5S')['total'])->toBe(29);
});

it('scores a double run with fifteens', function () {
    // 4-5-6 twice (4+5+6 twice, 5+K) = 6, pair of sixes = 2, two runs of three = 6.
    expect(Scoring::hand(['4H', '5D', '6C', '6S'], 'KD')['total'])->toBe(14);
});

it('only counts a four-card flush in the hand, not the crib', function () {
    expect(Scoring::hand(['2H', '4H', '8H', 'QH'], 'KS')['total'])->toBe(4)
        ->and(Scoring::hand(['2H', '4H', '8H', 'QH'], 'KS', isCrib: true)['total'])->toBe(0)
        ->and(Scoring::hand(['2H', '4H', '8H', 'QH'], 'KH', isCrib: true)['total'])->toBe(5);
});

it('scores nobs for the jack of the starter suit', function () {
    $items = Scoring::hand(['JH', 'AC', 'AD', '7S'], '2H')['items'];

    expect(collect($items)->firstWhere('kind', 'nobs'))->not->toBeNull();
});

it('scores pegging fifteens, pairs and runs', function () {
    expect(Scoring::peg(['5H', 'TS']))->toMatchArray([['kind' => 'fifteen', 'cards' => ['TS'], 'points' => 2]])
        ->and(array_sum(array_column(Scoring::peg(['7H', '7S', '7D']), 'points')))->toBe(6) // pair royal
        ->and(array_column(Scoring::peg(['4H', '6S', '5D']), 'points'))->toBe([2, 3]) // 15 and a run of 3
        ->and(Scoring::peg(['3H', '4S', '3D']))->toBe([]);
});

/** Black (non-dealer) gets the even cards, white the odd ones, then the starter. */
function fixedDeal(): array
{
    $black = ['KH', 'QH', 'JH', 'TH', '2C', '3C'];
    $white = ['KD', 'QD', 'JD', 'TD', '2D', '3D'];
    $deck = [];
    foreach (range(0, 5) as $i) {
        $deck[] = $black[$i];
        $deck[] = $white[$i];
    }
    $rest = array_values(array_diff(Scoring::deck(), $deck, ['9S']));

    return Cribbage::start(121, dealer: 'white', deck: [...$deck, '9S', ...$rest]);
}

it('plays a whole hand: crib, pegging, goes and the count', function () {
    $state = fixedDeal();
    expect($state['dealer'])->toBe('white')->and(Cribbage::waitingOn($state))->toBe(['white', 'black']);

    Cribbage::discard($state, 'black', ['2C', '3C']);
    expect(Cribbage::waitingOn($state))->toBe(['white']);
    Cribbage::discard($state, 'white', ['2D', '3D']);

    expect($state['starter'])->toBe('9S')->and($state['pegging']['turn'])->toBe('black');

    foreach ([['black', 'KH'], ['white', 'KD'], ['black', 'QH'], // 30, nobody can go: black 1
        ['white', 'QD'], ['black', 'JH'], ['white', 'JD'],         // pair of jacks, then white 1
        ['black', 'TH'], ['white', 'TD']] as [$seat, $card]) {    // pair, last card
        Cribbage::play($state, $seat, $card);
    }

    // Pegging: white 2+2+1+2+1, black 1. Count: each hand a run of 5 + flush of 4; white's crib 6.
    expect($state['scores'])->toBe(['white' => 23, 'black' => 10])
        ->and($state['last_round']['counts'][2]['total'])->toBe(6)
        ->and($state['round'])->toBe(2)
        ->and($state['dealer'])->toBe('black')
        ->and($state['phase'])->toBe('discard');
});

it('refuses cards that break the rules', function (callable $act) {
    $state = fixedDeal();
    expect(fn () => $act($state))->toThrow(ValidationException::class);
})->with([
    'card not in hand' => [fn (array $s) => Cribbage::discard($s, 'black', ['2D', '3C'])],
    'one card' => [fn (array $s) => Cribbage::discard($s, 'black', ['2C'])],
    'playing before the crib' => [fn (array $s) => Cribbage::play($s, 'black', 'KH')],
]);

it('plays random games to the end without breaking a rule', function () {
    foreach (range(1, 30) as $game) {
        $state = Cribbage::start(61);
        $actions = 0;
        while ($state['phase'] !== 'finished' && $actions++ < 2000) {
            $seat = Cribbage::waitingOn($state)[0];
            if ($state['phase'] === 'discard') {
                Cribbage::discard($state, $seat, array_slice($state['hands'][$seat], 0, 2));
            } else {
                $playable = array_values(array_filter($state['hands'][$seat],
                    fn ($c) => $state['pegging']['count'] + Scoring::value($c) <= 31));
                Cribbage::play($state, $seat, $playable[array_rand($playable)]);
            }
        }
        expect($state['phase'])->toBe('finished')
            ->and(max($state['scores']))->toBe(61)
            ->and($state['scores'][$state['winner']])->toBe(61);
    }
});
