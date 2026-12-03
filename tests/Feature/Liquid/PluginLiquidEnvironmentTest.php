<?php

declare(strict_types=1);

use App\Liquid\PluginLiquidEnvironment;
use App\Models\Plugin;
use OffloadProject\Toggle\Facades\Toggle;

beforeEach(function (): void {
    config(['toggle.driver' => 'database']);
});

function renderLiquidPlugin(string $markup): string
{
    return Plugin::factory()->create([
        'markup_language' => 'liquid',
        'render_markup' => $markup,
    ])->render('full');
}

it('renders filters inside conditions with the trmnl-liquid-laravel package by default', function (): void {
    $result = renderLiquidPlugin('{% assign items = "a,b" | split: "," %}{% if items | size > 1 %}many items{% endif %}');

    expect($result)->toContain('many items');
});

it('renders l_date strftime formats once with the trmnl-liquid-laravel package', function (): void {
    $result = renderLiquidPlugin('{{ "2025-01-11" | l_date: "%y %b", "ko" }}');

    expect($result)->toContain('25 1월');
});

it('keeps random_number available with the trmnl-liquid-laravel package', function (): void {
    $result = renderLiquidPlugin('{{ 0 | random_number: 7, 7 }}');

    expect($result)->toMatch('/>\s*7\s*</');
});

it('falls back to the previous renderer when the lab toggle is disabled', function (): void {
    Toggle::disable(PluginLiquidEnvironment::TOGGLE);

    // The previous renderer sizes QR codes with a quiet zone and fixed dimensions (29 * 11 = 319).
    $result = renderLiquidPlugin('{{ "test" | qr_code: 11 }} {{ "2025-01-11" | l_date: "%y %b", "ko" }}');

    expect($result)
        ->toContain('width="319"')
        ->toContain('25 1월');
});

it('resolves polling templates with the package url_encode for arrays', function (): void {
    $plugin = Plugin::factory()->create([
        'configuration' => ['ids' => ['a', 'b']],
    ]);

    expect($plugin->resolveLiquidVariables('?ids={{ ids | url_encode }}'))
        ->toBe('?ids='.urlencode('["a","b"]'));
});
