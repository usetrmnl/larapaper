<?php

declare(strict_types=1);

namespace App\Liquid\Filters;

use Keepsuit\Liquid\Filters\FiltersProvider;

/**
 * Filters the previous renderer offered that bnussbau/trmnl-liquid-laravel does not provide yet.
 *
 * Registered on top of the package environment. Remove once the package covers them.
 */
class TrmnlLiquidCompat extends FiltersProvider
{
    /**
     * Generate a random integer within an inclusive range
     *
     * @param  mixed  $_value  Piped value (ignored)
     * @param  mixed  $min  When alone, treated as upper bound (0–$min). With $max, treated as lower bound.
     * @param  mixed  $max  Upper bound of the range
     */
    public function random_number(mixed $_value, mixed $min = null, mixed $max = null): int
    {
        [$lower, $upper] = $this->randomBounds($min, $max);

        return random_int($lower, $upper);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function randomBounds(mixed $min, mixed $max): array
    {
        if ($min === null) {
            return [0, 100];
        }

        $lower = (int) $min;

        if ($max === null) {
            return [0, $lower];
        }

        return [min($lower, (int) $max), max($lower, (int) $max)];
    }
}
