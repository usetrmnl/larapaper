<?php

namespace Tests\Feature;

use App\Enums\FirmwareModel;
use App\Enums\ScaleLevel;
use App\Models\Device;
use App\Models\Firmware;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\Plugin;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

test('configure view displays last_refreshed_at timestamp', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create([
        'user_id' => $user->id,
        'last_refreshed_at' => now()->subMinutes(5),
    ]);

    $response = actingAs($user)
        ->get(route('devices.configure', $device));

    $response->assertOk()
        ->assertSee('5 minutes ago');
});

test('configure edit modal shows mirror checkbox and allows unchecking mirror', function (): void {
    $user = User::factory()->create();
    actingAs($user);

    $deviceAttributes = [
        'user_id' => $user->id,
        'width' => 800,
        'height' => 480,
        'rotate' => 0,
        'image_format' => 'png',
        'maximum_compatibility' => false,
    ];
    $sourceDevice = Device::factory()->create($deviceAttributes);
    $mirrorDevice = Device::factory()->create([
        ...$deviceAttributes,
        'mirror_device_id' => $sourceDevice->id,
    ]);

    $response = $this->get(route('devices.configure', $mirrorDevice));
    $response->assertOk()
        ->assertSee('Mirrors Device')
        ->assertSee('Select Device to Mirror');

    Livewire::test('devices.configure', ['device' => $mirrorDevice])
        ->set('is_mirror', false)
        ->call('updateDevice')
        ->assertHasNoErrors();

    $mirrorDevice->refresh();
    expect($mirrorDevice->mirror_device_id)->toBeNull();
});

test('configure update requires sleep mode times when sleep mode is enabled', function (): void {
    $user = User::factory()->create();
    actingAs($user);

    $device = Device::factory()->create([
        'user_id' => $user->id,
        'width' => 800,
        'height' => 480,
        'rotate' => 0,
        'image_format' => 'png',
        'sleep_mode_enabled' => true,
        'sleep_mode_from' => '22:00',
        'sleep_mode_to' => '06:00',
    ]);

    Livewire::test('devices.configure', ['device' => $device])
        ->set('sleep_mode_enabled', true)
        ->set('sleep_mode_from')
        ->set('sleep_mode_to', '06:00')
        ->call('updateDevice')
        ->assertHasErrors(['sleep_mode_from' => ['required_if']]);
});

test('enabling sleep mode applies default times when none are set', function (): void {
    $user = User::factory()->create();
    actingAs($user);

    $device = Device::factory()->create([
        'user_id' => $user->id,
        'width' => 800,
        'height' => 480,
        'rotate' => 0,
        'image_format' => 'png',
        'sleep_mode_enabled' => false,
        'sleep_mode_from' => null,
        'sleep_mode_to' => null,
    ]);

    Livewire::test('devices.configure', ['device' => $device])
        ->set('sleep_mode_enabled', true)
        ->assertSet('sleep_mode_from', '22:00')
        ->assertSet('sleep_mode_to', '06:00');
});

test('configure update saves the device scale level', function (): void {
    $user = User::factory()->create();
    actingAs($user);

    $device = Device::factory()->create([
        'user_id' => $user->id,
        'width' => 800,
        'height' => 480,
        'rotate' => 0,
        'image_format' => 'png',
        'maximum_compatibility' => false,
        'scale_level' => null,
    ]);

    Livewire::test('devices.configure', ['device' => $device])
        ->set('scale_level', 'regular')
        ->call('updateDevice')
        ->assertHasNoErrors();

    expect($device->refresh()->scale_level)->toBe(ScaleLevel::REGULAR);
});

test('configure update clears the device scale level when automatic is picked', function (): void {
    $user = User::factory()->create();
    actingAs($user);

    $device = Device::factory()->create([
        'user_id' => $user->id,
        'width' => 800,
        'height' => 480,
        'rotate' => 0,
        'image_format' => 'png',
        'maximum_compatibility' => false,
        'scale_level' => ScaleLevel::LARGE,
    ]);

    Livewire::test('devices.configure', ['device' => $device])
        ->assertSet('scale_level', 'large')
        ->set('scale_level', '')
        ->call('updateDevice')
        ->assertHasNoErrors();

    expect($device->refresh()->scale_level)->toBeNull();
});

test('configure update rejects an unknown scale level', function (): void {
    $user = User::factory()->create();
    actingAs($user);

    $device = Device::factory()->create([
        'user_id' => $user->id,
        'width' => 800,
        'height' => 480,
        'rotate' => 0,
        'image_format' => 'png',
        'maximum_compatibility' => false,
        'scale_level' => ScaleLevel::LARGE,
    ]);

    Livewire::test('devices.configure', ['device' => $device])
        ->set('scale_level', 'huge')
        ->call('updateDevice')
        ->assertHasErrors(['scale_level' => 'The selected scale level is invalid.']);

    expect($device->refresh()->scale_level)->toBe(ScaleLevel::LARGE);
});

test('sortPlaylistItem reorders playlist items by zero-based position', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    $playlist = Playlist::factory()->create(['device_id' => $device->id]);

    $first = PlaylistItem::factory()->create(['playlist_id' => $playlist->id, 'order' => 0]);
    $second = PlaylistItem::factory()->create(['playlist_id' => $playlist->id, 'order' => 1]);
    $third = PlaylistItem::factory()->create(['playlist_id' => $playlist->id, 'order' => 2]);

    $this->actingAs($user);

    Livewire::test('devices.configure', ['device' => $device])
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

    Livewire::test('devices.configure', ['device' => $device])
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

    Livewire::test('devices.configure', ['device' => $device])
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

    Livewire::test('devices.configure', ['device' => $device])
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

    Livewire::test('devices.configure', ['device' => $device])
        ->call('sortPlaylistItem', $item->id, 0, $destination->id)
        ->assertForbidden();

    expect($item->fresh()->playlist_id)->toBe($source->id);
});

test('devices configure shows a drag handle for a single-item playlist', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    $playlist = Playlist::factory()->create(['device_id' => $device->id]);
    PlaylistItem::factory()->create(['playlist_id' => $playlist->id, 'order' => 0]);

    $this->actingAs($user);

    Livewire::test('devices.configure', ['device' => $device])
        ->assertSeeHtml('wire:sort:handle')
        ->assertSeeHtml('data-sort-item')
        ->assertSeeHtml("draggable: '[data-sort-item]'")
        ->assertSeeHtml('wire:sort:group="device-'.$device->id.'"');
});

test('devices configure clearPluginImageCache clears recipe plugin cache and shows toast', function (): void {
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

    Livewire::test('devices.configure', ['device' => $device])
        ->call('clearPluginImageCache', $item->id)
        ->assertDispatched('toast-show');

    $plugin->refresh();
    expect($plugin->current_image)->toBeNull()
        ->and($plugin->current_image_metadata)->toBeNull();
});

test('devices configure clearPluginImageCache does nothing when plugin is not type recipe', function (): void {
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

    Livewire::test('devices.configure', ['device' => $device])
        ->call('clearPluginImageCache', $item->id)
        ->assertNotDispatched('toast-show');

    expect($plugin->fresh()->current_image)->toBe('webhook-uuid');
});

test('check firmware updates polls for new firmware and refreshes list', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);

    Http::preventStrayRequests();
    $baseUrl = config('services.trmnl.base_url');

    Http::fake([
        $baseUrl.'/api/firmware/latest' => Http::response([
            'model' => 'trmnl',
            'version' => '2.0.0',
            'url' => 'https://example.com/firmware.bin',
        ], 200),
    ]);

    Firmware::factory()->trmnl()->latest()->create([
        'version_tag' => '1.0.0',
    ]);

    $this->actingAs($user);

    $component = Livewire::test('devices.configure', ['device' => $device])
        ->set('selected_firmware_model', FirmwareModel::Trmnl->value)
        ->call('checkFirmwareUpdates');

    $latestFirmware = Firmware::query()
        ->where('version_tag', '2.0.0')
        ->forModel(FirmwareModel::Trmnl)
        ->first();

    expect($latestFirmware)->not->toBeNull()
        ->and($latestFirmware->latest)->toBeTrue()
        ->and(Firmware::where('version_tag', '1.0.0')->first()->latest)->toBeFalse();

    $component->assertSet('selected_firmware_id', $latestFirmware->id);
});

test('configure shows empty playlist next step', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    Playlist::factory()->create(['device_id' => $device->id]);

    $this->actingAs($user);

    Livewire::test('devices.configure', ['device' => $device])
        ->assertSee('This playlist is empty')
        ->assertSee(route('plugins.index'), false)
        ->assertSeeHtml('data-playlist-empty')
        ->assertSeeHtml('sorting:hidden')
        ->assertSeeHtml("draggable: '[data-sort-item]'")
        ->assertDontSeeHtml('wire:sort:item');
});

test('configure playlist item name links to the recipe', function (): void {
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

    Livewire::test('devices.configure', ['device' => $device])
        ->assertSee('Weather Glance')
        ->assertSee(route('plugins.recipe', $plugin), false);
});

test('configure playlist item name links to the native plugin instance', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    $playlist = Playlist::factory()->create(['device_id' => $device->id]);
    $plugin = Plugin::factory()->imageWebhook()->create([
        'user_id' => $user->id,
        'name' => 'Camera Feed',
    ]);
    PlaylistItem::factory()->create([
        'playlist_id' => $playlist->id,
        'plugin_id' => $plugin->id,
    ]);

    $this->actingAs($user);

    Livewire::test('devices.configure', ['device' => $device])
        ->assertSee('Camera Feed')
        ->assertSee(route('plugins.type-instance', ['type' => 'image_webhook', 'plugin' => $plugin]), false);
});

test('mirror url defaults to mirror mode and switches to display mode with the toggle', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id, 'api_key' => 'device-key']);

    Livewire::actingAs($user)
        ->test('devices.configure', ['device' => $device])
        ->assertSee('/mirror/index.html?api_key=device-key&amp;mode=mirror', false)
        ->set('simulate_physical_device', true)
        ->assertSee('/mirror/index.html?api_key=device-key&amp;mode=display', false);
});

test('configure rejects another users plugin as sleep screen', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    $foreignPlugin = Plugin::factory()->create(['user_id' => User::factory()->create()->id]);
    actingAs($user);

    Livewire::test('devices.configure', ['device' => $device])
        ->set('sleep_plugin_id', $foreignPlugin->id)
        ->call('updateDevice')
        ->assertHasErrors(['sleep_plugin_id']);

    expect($device->fresh()->sleep_plugin_id)->toBeNull();
});

test('configure accepts own plugin as sleep screen', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create([
        'user_id' => $user->id,
        'width' => 800,
        'height' => 480,
        'rotate' => 0,
        'image_format' => 'png',
        'maximum_compatibility' => false,
    ]);
    $plugin = Plugin::factory()->create(['user_id' => $user->id]);
    actingAs($user);

    Livewire::test('devices.configure', ['device' => $device])
        ->set('sleep_plugin_id', $plugin->id)
        ->call('updateDevice')
        ->assertHasNoErrors();

    expect($device->fresh()->sleep_plugin_id)->toBe($plugin->id);
});

test('configure forbids managing playlists of another users device', function (string $method): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    $foreignPlaylist = Playlist::factory()->create([
        'device_id' => Device::factory()->create(['user_id' => User::factory()->create()->id])->id,
        'name' => 'Foreign',
        'is_active' => true,
    ]);
    actingAs($user);

    Livewire::test('devices.configure', ['device' => $device])
        ->set('playlist_name', 'Hijacked')
        ->call($method, $foreignPlaylist->id)
        ->assertForbidden();

    expect($foreignPlaylist->fresh())
        ->name->toBe('Foreign')
        ->is_active->toBeTrue();
})->with(['togglePlaylistActive', 'editPlaylist', 'preparePlaylistEdit']);

test('configure forbids toggling playlist items of another users device', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    $foreignPlaylist = Playlist::factory()->for(Device::factory()->for(User::factory()))->create();
    $foreignItem = PlaylistItem::factory()->for($foreignPlaylist)->create(['is_active' => true]);
    actingAs($user);

    Livewire::test('devices.configure', ['device' => $device])
        ->call('togglePlaylistItemActive', $foreignItem->id)
        ->assertForbidden();

    expect($foreignItem->fresh()->is_active)->toBeTrue();
});

test('configure menu includes pause screen generation with the other device actions', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    actingAs($user);

    Livewire::test('devices.configure', ['device' => $device])
        ->assertSee('Pause Screen Generation')
        ->assertSee('Update Firmware')
        ->assertSee('Show Logs')
        ->assertSee('Mirror URL')
        ->assertSee('Delete Device');
});

test('user can pause screen generation from the device page', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    actingAs($user);

    Carbon::setTestNow('2026-08-04 12:00:00');

    Livewire::test('devices.configure', ['device' => $device])
        ->set('pause_duration', 60)
        ->call('pauseDevice', $device->id)
        ->assertHasNoErrors();

    expect($device->fresh()->pause_until?->equalTo(now()->addMinutes(60)))->toBeTrue();

    Carbon::setTestNow();
});

test('configure update stores and clears the cloud proxy api key', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create([
        'user_id' => $user->id,
        'width' => 800,
        'height' => 480,
        'rotate' => 0,
        'image_format' => 'png',
        'maximum_compatibility' => false,
        'proxy_cloud_api_key' => null,
    ]);
    actingAs($user);

    Livewire::test('devices.configure', ['device' => $device])
        ->assertSee('Cloud Proxy')
        ->set('proxy_cloud_api_key', 'cloud-key')
        ->call('updateDevice')
        ->assertHasNoErrors();

    expect($device->fresh()->proxy_cloud_api_key)->toBe('cloud-key');

    Livewire::test('devices.configure', ['device' => $device->fresh()])
        ->set('proxy_cloud_api_key', '')
        ->call('updateDevice')
        ->assertHasNoErrors();

    expect($device->fresh()->proxy_cloud_api_key)->toBeNull();
});

test('configure view offers re-pairing the device', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);

    actingAs($user)
        ->get(route('devices.configure', $device))
        ->assertOk()
        ->assertSee('Re-Pair Device')
        ->assertSee('Soft Reset');
});
