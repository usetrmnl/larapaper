<?php

/*
 * Covers the previous Liquid renderer (app/Liquid), deprecated in favour of bnussbau/trmnl-liquid-laravel.
 * Remove together with the old renderer.
 */

use App\Liquid\Filters\Uniqueness;

test('append_random appends a random string with 4 characters', function (): void {
    $filter = new Uniqueness();
    $result = $filter->append_random('chart-');

    // Check that the result starts with the prefix
    expect($result)->toStartWith('chart-');
    // Check that the result is longer than just the prefix (has random part)
    expect($result)->toHaveLength(mb_strlen('chart-') + 4);
});
