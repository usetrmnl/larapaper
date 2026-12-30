<?php

declare(strict_types=1);

use App\Models\Plugin;
use App\Models\User;
use Livewire\Livewire;

test('recipe editor renders for webhook data strategy', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $plugin = Plugin::factory()->create([
        'user_id' => $user->id,
        'plugin_type' => 'recipe',
        'data_strategy' => 'webhook',
    ]);

    $expectedUrl = route('api.custom_plugins.webhook', ['plugin' => $plugin->uuid]);

    Livewire::test('plugins.recipe', ['plugin' => $plugin])
        ->assertSee($expectedUrl, false)
        ->assertSee('How to push data?', false);
});

test('recipe editor webhook instructions modal includes companion setup details', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $plugin = Plugin::factory()->create([
        'user_id' => $user->id,
        'plugin_type' => 'recipe',
        'data_strategy' => 'webhook',
    ]);

    Livewire::test('plugins.recipe', ['plugin' => $plugin])
        ->assertSee('merge_variables', false)
        ->assertSee(url('/api/companion'), false)
        ->assertSee(route('settings.api-tokens'), false)
        ->assertSee('TRMNL Companion app', false);
});

test('rotating the webhook url issues a new uuid and retires the old url', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $plugin = Plugin::factory()->create([
        'user_id' => $user->id,
        'plugin_type' => 'recipe',
        'data_strategy' => 'webhook',
    ]);
    $oldUrl = route('api.custom_plugins.webhook', ['plugin' => $plugin->uuid]);

    $component = Livewire::test('plugins.recipe', ['plugin' => $plugin])
        ->call('rotateWebhookUrl');

    $newUrl = route('api.custom_plugins.webhook', ['plugin' => $plugin->fresh()->uuid]);

    expect($newUrl)->not->toBe($oldUrl);
    $component->assertSee($newUrl, false)->assertDontSee($oldUrl, false);
    $this->postJson($oldUrl, ['merge_variables' => ['a' => 1]])->assertNotFound();
    $this->postJson($newUrl, ['merge_variables' => ['a' => 1]])->assertOk();
});
