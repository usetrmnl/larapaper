<?php

declare(strict_types=1);

use App\Models\User;
use Livewire\Livewire;
use OffloadProject\Toggle\Facades\Toggle;

test('plugins api page documents companion app setup', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('plugins.api')
        ->assertSee('TRMNL Companion app', false)
        ->assertSee(url('/api/companion'), false)
        ->assertSee(route('settings.api-tokens'), false);
});

test('plugins api page documents mcp setup when mcp toggle is active', function (): void {
    Toggle::enable('mcp');
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('plugins.api')
        ->assertSee('API &amp; MCP', false)
        ->assertSee('MCP server URL')
        ->assertSee(url('/mcp'), false);
});

test('plugins api page hides mcp setup when mcp toggle is inactive', function (): void {
    Toggle::disable('mcp');
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('plugins.api')
        ->assertDontSee('MCP server URL')
        ->assertDontSee(url('/mcp'), false);
});

test('plugins index labels the api plugin as api and mcp when mcp toggle is active', function (): void {
    Toggle::enable('mcp');
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('plugins.index')
        ->assertSee('API &amp; MCP', false);
});
