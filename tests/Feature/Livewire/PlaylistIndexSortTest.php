<?php

declare(strict_types=1);

use App\Models\Device;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\Plugin;
use App\Models\User;
use Livewire\Livewire;

test('sortPlaylist persists the displayed order within the owned device', function (int $position): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    $first = Playlist::factory()->create(['device_id' => $device->id, 'name' => 'First playlist']);
    $second = Playlist::factory()->create(['device_id' => $device->id, 'name' => 'Second playlist']);
    $third = Playlist::factory()->create(['device_id' => $device->id, 'name' => 'Third playlist']);
    $otherDevice = Device::factory()->create(['user_id' => $user->id]);
    $unrelated = Playlist::factory()->create(['device_id' => $otherDevice->id]);
    $otherUser = User::factory()->create();
    $foreignDevice = Device::factory()->create(['user_id' => $otherUser->id]);
    $foreign = Playlist::factory()->create(['device_id' => $foreignDevice->id]);

    $expected = [$first, $second];
    array_splice($expected, min($position, count($expected)), 0, [$third]);
    $names = array_map(fn (Playlist $playlist): string => $playlist->name, $expected);

    $this->actingAs($user);

    Livewire::test('playlists.index')
        ->assertSeeHtml('wire:sort="sortPlaylist"')
        ->assertSeeHtml('wire:sort:item="'.$third->id.'"')
        ->assertSeeHtml('data-playlist-sort-handle')
        ->assertSeeHtml("draggable: '[data-sort-playlist]'")
        ->assertSeeHtml("handle: '[data-playlist-sort-handle]'")
        ->call('sortPlaylist', $third->id, $position)
        ->assertHasNoErrors()
        ->assertSeeInOrder($names);

    Livewire::test('playlists.index')->assertSeeInOrder($names);

    expect($device->playlists()->orderBy('order')->pluck('id')->all())
        ->toBe(array_map(fn (Playlist $playlist): int => $playlist->id, $expected))
        ->and($device->playlists()->orderBy('order')->pluck('order')->all())->toBe([0, 1, 2])
        ->and($unrelated->fresh()->order)->toBe(0)
        ->and($foreign->fresh()->order)->toBe(0);
})->with([0, 1, 2, 20]);

test('sortPlaylist supports existing tied orders and appends new playlists', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    $first = Playlist::factory()->create(['device_id' => $device->id, 'name' => 'First playlist']);
    $second = Playlist::factory()->create(['device_id' => $device->id, 'name' => 'Second playlist']);
    $device->playlists()->update(['order' => 0]);

    $this->actingAs($user);

    Livewire::test('playlists.index')
        ->assertSeeInOrder(['First playlist', 'Second playlist'])
        ->call('sortPlaylist', $second->id, 0)
        ->assertHasNoErrors();

    $new = Playlist::factory()->create(['device_id' => $device->id, 'name' => 'New playlist']);

    Livewire::test('playlists.index')
        ->assertSeeInOrder(['Second playlist', 'First playlist', 'New playlist']);

    expect($device->playlists()->orderBy('order')->pluck('id')->all())
        ->toBe([$second->id, $first->id, $new->id])
        ->and($new->order)->toBe(2);
});

test('sortPlaylist does not reorder another users playlists', function (): void {
    $owner = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $owner->id]);
    $first = Playlist::factory()->create(['device_id' => $device->id]);
    $second = Playlist::factory()->create(['device_id' => $device->id]);

    $this->actingAs(User::factory()->create());

    Livewire::test('playlists.index')
        ->call('sortPlaylist', $second->id, 0)
        ->assertForbidden();

    expect($first->fresh()->order)->toBe(0)
        ->and($second->fresh()->order)->toBe(1);
});

test('sortPlaylist validates browser input before changing order', function (string $field, mixed $value): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    $first = Playlist::factory()->create(['device_id' => $device->id]);
    $second = Playlist::factory()->create(['device_id' => $device->id]);
    $parameters = ['id' => $second->id, 'position' => 0];
    $parameters[$field] = $value;

    $this->actingAs($user);

    Livewire::test('playlists.index')
        ->call('sortPlaylist', $parameters['id'], $parameters['position'])
        ->assertHasErrors([$field]);

    expect($first->fresh()->order)->toBe(0)
        ->and($second->fresh()->order)->toBe(1);
})->with([
    'non-integer id' => ['id', 'invalid'],
    'fractional id' => ['id', 1.5],
    'negative id' => ['id', -1],
    'array id' => ['id', [1]],
    'missing id' => ['id', null],
    'non-integer position' => ['position', 'invalid'],
    'fractional position' => ['position', 0.5],
    'negative position' => ['position', -1],
    'array position' => ['position', [0]],
    'missing position' => ['position', null],
]);

test('sortPlaylistItem reorders playlist items by zero-based position', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    $playlist = Playlist::factory()->create(['device_id' => $device->id]);

    $first = PlaylistItem::factory()->create(['playlist_id' => $playlist->id, 'order' => 0]);
    $second = PlaylistItem::factory()->create(['playlist_id' => $playlist->id, 'order' => 1]);
    $third = PlaylistItem::factory()->create(['playlist_id' => $playlist->id, 'order' => 2]);

    $this->actingAs($user);

    Livewire::test('playlists.index')
        ->call('sortPlaylistItem', $second->id, 0);

    expect(PlaylistItem::query()->find($second->id)?->order)->toBe(0)
        ->and(PlaylistItem::query()->find($first->id)?->order)->toBe(1)
        ->and(PlaylistItem::query()->find($third->id)?->order)->toBe(2);
});

test('sortPlaylistItem reorders within a playlist when given that playlist id', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    $playlist = Playlist::factory()->create(['device_id' => $device->id]);

    $first = PlaylistItem::factory()->create(['playlist_id' => $playlist->id, 'order' => 0]);
    $second = PlaylistItem::factory()->create(['playlist_id' => $playlist->id, 'order' => 1]);
    $third = PlaylistItem::factory()->create(['playlist_id' => $playlist->id, 'order' => 2]);

    $this->actingAs($user);

    Livewire::test('playlists.index')
        ->call('sortPlaylistItem', $third->id, 0, $playlist->id);

    expect(PlaylistItem::query()->find($third->id)?->order)->toBe(0)
        ->and(PlaylistItem::query()->find($first->id)?->order)->toBe(1)
        ->and(PlaylistItem::query()->find($second->id)?->order)->toBe(2);
});

test('sortPlaylistItem moves an item to another playlist on the same device', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    $source = Playlist::factory()->create(['device_id' => $device->id]);
    $destination = Playlist::factory()->create(['device_id' => $device->id]);

    $keep = PlaylistItem::factory()->create(['playlist_id' => $source->id, 'order' => 0]);
    $moving = PlaylistItem::factory()->create(['playlist_id' => $source->id, 'order' => 1]);
    $existing = PlaylistItem::factory()->create(['playlist_id' => $destination->id, 'order' => 0]);

    $this->actingAs($user);

    Livewire::test('playlists.index')
        ->call('sortPlaylistItem', $moving->id, 0, $destination->id);

    expect($moving->fresh()->playlist_id)->toBe($destination->id)
        ->and($moving->fresh()->order)->toBe(0)
        ->and($existing->fresh()->order)->toBe(1)
        ->and($keep->fresh()->playlist_id)->toBe($source->id)
        ->and($keep->fresh()->order)->toBe(0);
});

test('sortPlaylistItem moves an item onto an empty playlist', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    $source = Playlist::factory()->create(['device_id' => $device->id]);
    $destination = Playlist::factory()->create(['device_id' => $device->id]);

    $remaining = PlaylistItem::factory()->create(['playlist_id' => $source->id, 'order' => 0]);
    $moving = PlaylistItem::factory()->create(['playlist_id' => $source->id, 'order' => 1]);

    $this->actingAs($user);

    Livewire::test('playlists.index')
        ->call('sortPlaylistItem', $moving->id, 0, $destination->id);

    expect($moving->fresh()->playlist_id)->toBe($destination->id)
        ->and($moving->fresh()->order)->toBe(0)
        ->and($remaining->fresh()->order)->toBe(0)
        ->and($destination->fresh()->items)->toHaveCount(1);
});

test('sortPlaylistItem rejects moving to a playlist on another device', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    $otherDevice = Device::factory()->create(['user_id' => $user->id]);
    $source = Playlist::factory()->create(['device_id' => $device->id]);
    $destination = Playlist::factory()->create(['device_id' => $otherDevice->id]);

    $item = PlaylistItem::factory()->create(['playlist_id' => $source->id, 'order' => 0]);

    $this->actingAs($user);

    Livewire::test('playlists.index')
        ->call('sortPlaylistItem', $item->id, 0, $destination->id)
        ->assertForbidden();

    expect($item->fresh()->playlist_id)->toBe($source->id);
});

test('sortPlaylistItem does not reorder when user does not own the device', function (): void {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $owner->id]);
    $playlist = Playlist::factory()->create(['device_id' => $device->id]);

    $first = PlaylistItem::factory()->create(['playlist_id' => $playlist->id, 'order' => 0]);
    $target = PlaylistItem::factory()->create(['playlist_id' => $playlist->id, 'order' => 1]);

    $this->actingAs($intruder);

    Livewire::test('playlists.index')
        ->call('sortPlaylistItem', $target->id, 0)
        ->assertForbidden();

    expect(PlaylistItem::query()->find($target->id)?->order)->toBe(1)
        ->and(PlaylistItem::query()->find($first->id)?->order)->toBe(0);
});

test('sortPlaylistItem rejects moving to another users playlist', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $ownerDevice = Device::factory()->create(['user_id' => $owner->id]);
    $otherDevice = Device::factory()->create(['user_id' => $other->id]);
    $source = Playlist::factory()->create(['device_id' => $ownerDevice->id]);
    $destination = Playlist::factory()->create(['device_id' => $otherDevice->id]);

    $item = PlaylistItem::factory()->create(['playlist_id' => $source->id, 'order' => 0]);

    $this->actingAs($owner);

    Livewire::test('playlists.index')
        ->call('sortPlaylistItem', $item->id, 0, $destination->id)
        ->assertForbidden();

    expect($item->fresh()->playlist_id)->toBe($source->id);
});

test('playlists index shows a drag handle for a single-item playlist', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    $playlist = Playlist::factory()->create(['device_id' => $device->id]);
    PlaylistItem::factory()->create(['playlist_id' => $playlist->id, 'order' => 0]);

    $this->actingAs($user);

    Livewire::test('playlists.index')
        ->assertSeeHtml('wire:sort:handle')
        ->assertSeeHtml('data-sort-item')
        ->assertSeeHtml("draggable: '[data-sort-item]'")
        ->assertSeeHtml('wire:sort:group="device-'.$device->id.'"');
});

test('clearPluginImageCache nulls current_image and metadata for the playlist item plugin', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    $playlist = Playlist::factory()->create(['device_id' => $device->id]);
    $plugin = Plugin::factory()->create([
        'user_id' => $user->id,
        'plugin_type' => 'recipe',
        'current_image' => 'cached-uuid',
        'current_image_metadata' => ['width' => 800, 'height' => 480],
    ]);
    $item = PlaylistItem::factory()->create([
        'playlist_id' => $playlist->id,
        'plugin_id' => $plugin->id,
    ]);

    $this->actingAs($user);

    Livewire::test('playlists.index')
        ->call('clearPluginImageCache', $item->id)
        ->assertDispatched('toast-show');

    $plugin->refresh();
    expect($plugin->current_image)->toBeNull()
        ->and($plugin->current_image_metadata)->toBeNull();
});

test('clearPluginImageCache does nothing when plugin is not type recipe', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    $playlist = Playlist::factory()->create(['device_id' => $device->id]);
    $plugin = Plugin::factory()->imageWebhook()->create([
        'user_id' => $user->id,
        'current_image' => 'webhook-uuid',
        'current_image_metadata' => ['width' => 800, 'height' => 480],
    ]);
    $item = PlaylistItem::factory()->create([
        'playlist_id' => $playlist->id,
        'plugin_id' => $plugin->id,
    ]);

    $this->actingAs($user);

    Livewire::test('playlists.index')
        ->call('clearPluginImageCache', $item->id)
        ->assertNotDispatched('toast-show');

    expect($plugin->fresh()->current_image)->toBe('webhook-uuid')
        ->and($plugin->fresh()->current_image_metadata)->toBeArray();
});

test('clearPluginImageCache does nothing for mashup playlist items', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    $playlist = Playlist::factory()->create(['device_id' => $device->id]);
    $p1 = Plugin::factory()->create([
        'user_id' => $user->id,
        'current_image' => 'uuid-one',
        'current_image_metadata' => ['width' => 400],
    ]);
    $p2 = Plugin::factory()->create([
        'user_id' => $user->id,
        'current_image' => 'uuid-two',
        'current_image_metadata' => ['width' => 400],
    ]);
    $item = PlaylistItem::factory()->create([
        'playlist_id' => $playlist->id,
        'plugin_id' => $p1->id,
        'mashup' => [
            'mashup_layout' => '1Lx1R',
            'mashup_name' => 'Mash',
            'plugin_ids' => [$p1->id, $p2->id],
        ],
    ]);

    $this->actingAs($user);

    Livewire::test('playlists.index')
        ->call('clearPluginImageCache', $item->id);

    expect($p1->fresh()->current_image)->toBe('uuid-one')
        ->and($p1->fresh()->current_image_metadata)->toBeArray()
        ->and($p2->fresh()->current_image)->toBe('uuid-two')
        ->and($p2->fresh()->current_image_metadata)->toBeArray();
});

test('clearPluginImageCache aborts when user does not own the device', function (): void {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $owner->id]);
    $playlist = Playlist::factory()->create(['device_id' => $device->id]);
    $plugin = Plugin::factory()->create([
        'user_id' => $owner->id,
        'plugin_type' => 'recipe',
        'current_image' => 'keep-me',
        'current_image_metadata' => ['width' => 100],
    ]);
    $item = PlaylistItem::factory()->create([
        'playlist_id' => $playlist->id,
        'plugin_id' => $plugin->id,
    ]);

    $this->actingAs($intruder);

    Livewire::test('playlists.index')
        ->call('clearPluginImageCache', $item->id)
        ->assertForbidden();

    expect($plugin->fresh()->current_image)->toBe('keep-me');
});

test('playlists index shows empty playlist next step', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    Playlist::factory()->create(['device_id' => $device->id]);

    $this->actingAs($user);

    Livewire::test('playlists.index')
        ->assertSee('This playlist is empty')
        ->assertSee(route('plugins.index'), false)
        ->assertSeeHtml('data-playlist-empty')
        ->assertSeeHtml('sorting:hidden')
        ->assertSeeHtml("draggable: '[data-sort-item]'")
        ->assertDontSeeHtml('wire:key="playlist-item-');
});

test('playlists index item name links to the recipe', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    $playlist = Playlist::factory()->create(['device_id' => $device->id]);
    $plugin = Plugin::factory()->create([
        'user_id' => $user->id,
        'plugin_type' => 'recipe',
        'name' => 'Weather Glance',
    ]);
    PlaylistItem::factory()->create([
        'playlist_id' => $playlist->id,
        'plugin_id' => $plugin->id,
    ]);

    $this->actingAs($user);

    Livewire::test('playlists.index')
        ->assertSee('Weather Glance')
        ->assertSee(route('plugins.recipe', $plugin), false);
});
