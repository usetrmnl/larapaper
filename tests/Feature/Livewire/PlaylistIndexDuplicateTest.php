<?php

declare(strict_types=1);

use App\Enums\TextScaleLevel;
use App\Models\Device;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\Plugin;
use App\Models\User;
use Livewire\Livewire;

test('playlists index duplicates a playlist with its schedule and items', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    $playlist = Playlist::factory()->create([
        'device_id' => $device->id,
        'name' => 'Morning',
        'is_active' => true,
        'weekdays' => [1, 2, 3],
        'active_from' => '07:00',
        'active_until' => '09:30',
        'refresh_time' => 300,
    ]);
    $first = Plugin::factory()->create(['user_id' => $user->id]);
    $second = Plugin::factory()->create(['user_id' => $user->id]);
    PlaylistItem::createMashup($playlist, '1Lx1R', [$first->id, $second->id], 'Side by side', 2);
    PlaylistItem::factory()->create([
        'playlist_id' => $playlist->id,
        'plugin_id' => $first->id,
        'order' => 1,
        'is_active' => false,
        'last_displayed_at' => now(),
        'text_scale_level' => TextScaleLevel::LARGE,
    ]);

    $this->actingAs($user);

    Livewire::test('playlists.index')
        ->assertSee('Duplicate playlist')
        ->call('duplicatePlaylist', $playlist->id)
        ->assertHasNoErrors()
        ->assertDispatched('toast-show')
        ->assertSee('Morning (copy)');

    $copy = $device->playlists()->whereKeyNot($playlist->id)->sole();

    expect($copy->name)->toBe('Morning (copy)')
        ->and($copy->is_active)->toBeFalse()
        ->and($copy->weekdays)->toBe([1, 2, 3])
        ->and($copy->active_from->format('H:i'))->toBe('07:00')
        ->and($copy->active_until->format('H:i'))->toBe('09:30')
        ->and($copy->refresh_time)->toBe(300);

    [$single, $mashup] = $copy->items()->orderBy('order')->get()->all();

    expect($single->plugin_id)->toBe($first->id)
        ->and($single->order)->toBe(1)
        ->and($single->is_active)->toBeFalse()
        ->and($single->last_displayed_at)->toBeNull()
        ->and($single->text_scale_level)->toBe(TextScaleLevel::LARGE)
        ->and($mashup->order)->toBe(2)
        ->and($mashup->getMashupLayoutType())->toBe('1Lx1R')
        ->and($mashup->getMashupPluginIds())->toBe([$first->id, $second->id]);

    expect($playlist->fresh()->is_active)->toBeTrue()
        ->and($playlist->items()->count())->toBe(2);
});

test('playlists index keeps the name of a duplicate within the column length', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $user->id]);
    $playlist = Playlist::factory()->create(['device_id' => $device->id, 'name' => str_repeat('a', 255)]);

    $this->actingAs($user);

    Livewire::test('playlists.index')
        ->call('duplicatePlaylist', $playlist->id)
        ->assertHasNoErrors();

    $copy = $device->playlists()->whereKeyNot($playlist->id)->sole();

    expect($copy->name)->toBe(str_repeat('a', 248).' (copy)');
});

test('playlists index does not duplicate a playlist of another user', function (): void {
    $owner = User::factory()->create();
    $device = Device::factory()->create(['user_id' => $owner->id]);
    $playlist = Playlist::factory()->create(['device_id' => $device->id]);

    $this->actingAs(User::factory()->create());

    Livewire::test('playlists.index')
        ->call('duplicatePlaylist', $playlist->id)
        ->assertForbidden();

    expect(Playlist::query()->count())->toBe(1);
});
