<?php

declare(strict_types=1);

use App\Models\Plugin;
use App\Models\User;
use Livewire\Livewire;

test('lists only the user recipe plugins', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $recipe = Plugin::factory()->create(['user_id' => $user->id, 'name' => 'My Recipe']);
    Plugin::factory()->imageWebhook()->create(['user_id' => $user->id, 'name' => 'My Webhook Image']);
    Plugin::factory()->create(['user_id' => User::factory()->create()->id, 'name' => 'Someone Elses Recipe']);

    Livewire::test('plugins.index')
        ->assertSee('My Recipe')
        ->assertSee(route('plugins.recipe', ['plugin' => $recipe->id]), false)
        ->assertDontSee('My Webhook Image')
        ->assertDontSee('Someone Elses Recipe');
});

test('keeps plugin data out of the livewire snapshot', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $largeMarkup = str_repeat('large-markup-content ', 5000);
    Plugin::factory()->create([
        'user_id' => $user->id,
        'name' => 'Heavy Recipe',
        'render_markup_view' => $largeMarkup,
        'configuration' => ['blob' => $largeMarkup],
    ]);

    $component = Livewire::test('plugins.index')->assertSee('Heavy Recipe');

    expect($component->snapshot['data'])->not->toHaveKey('plugins')
        ->and(json_encode($component->snapshot))->not->toContain('large-markup-content');
});

test('shows a newly installed plugin after the plugin-installed event', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $component = Livewire::test('plugins.index')->assertDontSee('Fresh Install');

    Plugin::factory()->create(['user_id' => $user->id, 'name' => 'Fresh Install']);

    $component->dispatch('plugin-installed')->assertSee('Fresh Install');
});

test('sorts plugins by name', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    Plugin::factory()->create(['user_id' => $user->id, 'name' => 'Zulu Recipe']);
    Plugin::factory()->create(['user_id' => $user->id, 'name' => 'Alpha Recipe']);

    Livewire::test('plugins.index')
        ->set('sortBy', 'name_asc')
        ->assertSeeInOrder(['Alpha Recipe', 'Zulu Recipe'])
        ->set('sortBy', 'name_desc')
        ->assertSeeInOrder(['Zulu Recipe', 'Alpha Recipe']);
});
