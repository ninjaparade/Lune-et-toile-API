<?php

namespace App\Support\Cribbage;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Ranks the 15 ways to put two of six cards in the crib by expected points.
 *
 * Your hand is scored exactly over all 46 possible starters. The crib also depends on the
 * two cards your opponent throws, so it is estimated from a fixed sample of their throws
 * and the starter (the same hand always gets the same advice). The crib counts for you
 * when you deal and against you when you don't.
 */
class DiscardAdvisor
{
    /** Opponent throws and starters sampled per discard for the crib estimate. */
    public const CRIB_SAMPLES = 500;

    /**
     * @param  list<string>  $six
     * @return list<array{discard: list<string>, keep: list<string>, hand: float, crib: float, net: float}>
     */
    public static function rank(array $six, bool $isDealer): array
    {
        $unseen = array_values(array_diff(Scoring::deck(), $six));
        $samples = self::cribSamples($six, $unseen);

        $options = [];
        for ($i = 0; $i < 6; $i++) {
            for ($j = $i + 1; $j < 6; $j++) {
                $discard = [$six[$i], $six[$j]];
                $keep = array_values(array_diff($six, $discard));

                $hand = 0;
                foreach ($unseen as $starter) {
                    $hand += Scoring::total($keep, $starter);
                }
                $hand /= count($unseen);

                $crib = 0;
                foreach ($samples as [$a, $b, $starter]) {
                    $crib += Scoring::total([...$discard, $a, $b], $starter, isCrib: true);
                }
                $crib /= count($samples);

                $options[] = [
                    'discard' => $discard,
                    'keep' => $keep,
                    'hand' => round($hand, 1),
                    'crib' => round($crib, 1),
                    'net' => round($isDealer ? $hand + $crib : $hand - $crib, 1),
                ];
            }
        }

        usort($options, fn ($x, $y) => $y['net'] <=> $x['net']);

        return $options;
    }

    /**
     * The opponent's two cards and the starter, drawn from the cards you can't see. Seeded
     * by the hand so the advice doesn't change between looks.
     *
     * @param  list<string>  $six
     * @param  list<string>  $unseen
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private static function cribSamples(array $six, array $unseen): array
    {
        $sorted = $six;
        sort($sorted);
        $random = new Randomizer(new Mt19937(crc32(implode('', $sorted))));

        $samples = [];
        for ($n = 0; $n < self::CRIB_SAMPLES; $n++) {
            $picked = $random->pickArrayKeys($unseen, 3);
            $samples[] = array_map(fn ($k) => $unseen[$k], $random->shuffleArray($picked));
        }

        return $samples;
    }
}
