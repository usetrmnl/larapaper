<?php

declare(strict_types=1);

use App\Models\Plugin;
use App\Models\User;
use Livewire\Livewire;

test('recipe settings save and clear the data timeout cache', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $plugin = Plugin::factory()->create([
        'user_id' => $user->id,
        'plugin_type' => 'recipe',
        'data_strategy' => 'polling',
        'polling_url' => 'https://example.com/api/weather',
        'polling_verb' => 'get',
        'data_stale_minutes' => 60,
    ]);

    $component = Livewire::test('plugins.recipe', ['plugin' => $plugin])
        ->assertSee('Serve cached data on timeout for minutes')
        ->set('data_timeout_cache', 120)
        ->call('editSettings')
        ->assertHasNoErrors();

    expect($plugin->fresh()->data_timeout_cache)->toBe(120);

    $component->set('data_timeout_cache', null)
        ->call('editSettings')
        ->assertHasNoErrors();

    expect($plugin->fresh()->data_timeout_cache)->toBeNull();
});
