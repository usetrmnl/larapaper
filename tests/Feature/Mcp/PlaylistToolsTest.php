<?php

use App\Mcp\Servers\McpServer;
use App\Mcp\Tools\AddPlaylistItemTool;
use App\Mcp\Tools\CreatePlaylistTool;
use App\Mcp\Tools\DeletePlaylistTool;
use App\Mcp\Tools\ListPlaylistsTool;
use App\Mcp\Tools\RemovePlaylistItemTool;
use App\Mcp\Tools\UpdatePlaylistItemTool;
use App\Mcp\Tools\UpdatePlaylistTool;
use App\Models\Device;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\Plugin;
use App\Models\User;
use OffloadProject\Toggle\Facades\Toggle;

beforeEach(function (): void {
    Toggle::enable('mcp');
});

function playlistFor(User $user, array $attributes = []): Playlist
{
    return Playlist::factory()
        ->for(Device::factory()->for($user))
        ->create([
            'is_active' => true,
            'weekdays' => null,
            'active_from' => null,
            'active_until' => null,
            ...$attributes,
        ]);
}

test('list playlists returns only the authenticated users playlists with their items', function (): void {
    $user = User::factory()->create();
    $playlist = playlistFor($user, ['name' => 'Morning']);
    $recipe = Plugin::factory()->for($user)->create(['name' => 'Weather']);
    PlaylistItem::factory()->for($playlist)->for($recipe)->create();
    playlistFor(User::factory()->create(), ['name' => 'Someone Else']);

    McpServer::actingAs($user)
        ->tool(ListPlaylistsTool::class)
        ->assertOk()
        ->assertSee('Morning')
        ->assertSee('Weather')
        ->assertDontSee('Someone Else');
});

test('create playlist adds a scheduled playlist to the users device', function (): void {
    $user = User::factory()->create();
    $device = Device::factory()->for($user)->create();

    McpServer::actingAs($user)
        ->tool(CreatePlaylistTool::class, [
            'device_id' => $device->id,
            'name' => 'Weekdays',
            'weekdays' => [1, 2, 3, 4, 5],
            'active_from' => '06:00',
            'active_until' => '09:00',
            'refresh_time' => 300,
        ])
        ->assertOk()
        ->assertSee('Weekdays');

    $playlist = $device->playlists()->sole();

    expect($playlist->weekdays)->toBe([1, 2, 3, 4, 5])
        ->and($playlist->active_from->format('H:i'))->toBe('06:00')
        ->and($playlist->active_until->format('H:i'))->toBe('09:00')
        ->and($playlist->refresh_time)->toBe(300)
        ->and($playlist->is_active)->toBeTrue();
});

test('create playlist refuses another users device', function (): void {
    $user = User::factory()->create();
    $otherDevice = Device::factory()->for(User::factory())->create();

    McpServer::actingAs($user)
        ->tool(CreatePlaylistTool::class, ['device_id' => $otherDevice->id, 'name' => 'Sneaky'])
        ->assertHasErrors(['Device not found.']);

    expect(Playlist::query()->count())->toBe(0);
});

test('update playlist changes active days and refresh time', function (): void {
    $user = User::factory()->create();
    $playlist = playlistFor($user, ['refresh_time' => 900]);

    McpServer::actingAs($user)
        ->tool(UpdatePlaylistTool::class, ['id' => $playlist->id, 'weekdays' => [0, 6], 'refresh_time' => 120])
        ->assertOk();

    expect($playlist->refresh())
        ->weekdays->toBe([0, 6])
        ->refresh_time->toBe(120)
        ->name->toBe($playlist->name);
});

test('update playlist clears settings passed as null or an empty list', function (): void {
    $user = User::factory()->create();
    $playlist = playlistFor($user, ['weekdays' => [1], 'refresh_time' => 900, 'active_from' => '08:00', 'active_until' => '10:00']);

    McpServer::actingAs($user)
        ->tool(UpdatePlaylistTool::class, ['id' => $playlist->id, 'weekdays' => [], 'refresh_time' => null, 'active_from' => null, 'active_until' => null])
        ->assertOk();

    expect($playlist->refresh())
        ->weekdays->toBeNull()
        ->refresh_time->toBeNull()
        ->active_from->toBeNull()
        ->active_until->toBeNull();
});

test('update playlist rejects a refresh time under 60 seconds', function (): void {
    $user = User::factory()->create();
    $playlist = playlistFor($user, ['refresh_time' => 900]);

    McpServer::actingAs($user)
        ->tool(UpdatePlaylistTool::class, ['id' => $playlist->id, 'refresh_time' => 30])
        ->assertHasErrors();

    expect($playlist->refresh()->refresh_time)->toBe(900);
});

test('update playlist refuses another users playlist', function (): void {
    $user = User::factory()->create();
    $playlist = playlistFor(User::factory()->create(), ['is_active' => true]);

    McpServer::actingAs($user)
        ->tool(UpdatePlaylistTool::class, ['id' => $playlist->id, 'is_active' => false])
        ->assertHasErrors(['Playlist not found.']);

    expect($playlist->refresh()->is_active)->toBeTrue();
});

test('add playlist item appends a single recipe', function (): void {
    $user = User::factory()->create();
    $playlist = playlistFor($user);
    PlaylistItem::factory()->for($playlist)->for(Plugin::factory()->for($user))->create(['order' => 4]);
    $recipe = Plugin::factory()->for($user)->create();

    McpServer::actingAs($user)
        ->tool(AddPlaylistItemTool::class, ['playlist_id' => $playlist->id, 'recipe_ids' => [$recipe->id]])
        ->assertOk();

    $item = $playlist->items()->where('plugin_id', $recipe->id)->sole();

    expect($item)
        ->order->toBe(5)
        ->is_active->toBeTrue()
        ->isMashup()->toBeFalse();
});

test('add playlist item creates a mashup', function (): void {
    $user = User::factory()->create();
    $playlist = playlistFor($user);
    $left = Plugin::factory()->for($user)->create(['name' => 'Weather']);
    $right = Plugin::factory()->for($user)->create(['name' => 'Calendar']);

    McpServer::actingAs($user)
        ->tool(AddPlaylistItemTool::class, [
            'playlist_id' => $playlist->id,
            'recipe_ids' => [$left->id, $right->id],
            'layout' => '1Lx1R',
        ])
        ->assertOk()
        ->assertSee('Weather | Calendar');

    expect($playlist->items()->sole())
        ->getMashupLayoutType()->toBe('1Lx1R')
        ->getMashupPluginIds()->toBe([$left->id, $right->id])
        ->getMashupName()->toBe('Weather Mashup');
});

test('add playlist item rejects a recipe count that does not fit the layout', function (): void {
    $user = User::factory()->create();
    $playlist = playlistFor($user);
    $recipe = Plugin::factory()->for($user)->create();

    McpServer::actingAs($user)
        ->tool(AddPlaylistItemTool::class, ['playlist_id' => $playlist->id, 'recipe_ids' => [$recipe->id], 'layout' => '2x2'])
        ->assertHasErrors(['Layout 2x2 needs exactly 4 recipe_ids, got 1.']);

    expect($playlist->items()->count())->toBe(0);
});

test('add playlist item rejects plugins that are not the users recipes', function (string $case): void {
    $user = User::factory()->create();
    $playlist = playlistFor($user);
    $plugin = $case === 'other user'
        ? Plugin::factory()->for(User::factory())->create()
        : Plugin::factory()->for($user)->imageWebhook()->create();

    McpServer::actingAs($user)
        ->tool(AddPlaylistItemTool::class, ['playlist_id' => $playlist->id, 'recipe_ids' => [$plugin->id]])
        ->assertHasErrors(['Recipe not found']);

    expect($playlist->items()->count())->toBe(0);
})->with(['other user', 'native plugin']);

test('update playlist item reorders and toggles an item', function (): void {
    $user = User::factory()->create();
    $playlist = playlistFor($user);
    $first = PlaylistItem::factory()->for($playlist)->for(Plugin::factory()->for($user))->create(['order' => 0, 'is_active' => true]);
    $second = PlaylistItem::factory()->for($playlist)->for(Plugin::factory()->for($user))->create(['order' => 1]);

    McpServer::actingAs($user)
        ->tool(UpdatePlaylistItemTool::class, ['id' => $first->id, 'position' => 1, 'is_active' => false])
        ->assertOk();

    expect($second->refresh()->order)->toBe(0)
        ->and($first->refresh())
        ->order->toBe(1)
        ->is_active->toBeFalse();
});

test('update playlist item moves an item to another playlist on the same device', function (): void {
    $user = User::factory()->create();
    $source = playlistFor($user);
    $destination = Playlist::factory()->for($source->device)->create();
    $item = PlaylistItem::factory()->for($source)->for(Plugin::factory()->for($user))->create();

    McpServer::actingAs($user)
        ->tool(UpdatePlaylistItemTool::class, ['id' => $item->id, 'playlist_id' => $destination->id])
        ->assertOk();

    expect($item->refresh()->playlist_id)->toBe($destination->id);
});

test('update playlist item refuses a move to a playlist on another device', function (): void {
    $user = User::factory()->create();
    $source = playlistFor($user);
    $otherDevicePlaylist = playlistFor($user);
    $item = PlaylistItem::factory()->for($source)->for(Plugin::factory()->for($user))->create();

    McpServer::actingAs($user)
        ->tool(UpdatePlaylistItemTool::class, ['id' => $item->id, 'playlist_id' => $otherDevicePlaylist->id])
        ->assertHasErrors(['Items can only move between playlists of the same device.']);

    expect($item->refresh()->playlist_id)->toBe($source->id);
});

test('update playlist item turns a single recipe into a mashup', function (): void {
    $user = User::factory()->create();
    $playlist = playlistFor($user);
    $top = Plugin::factory()->for($user)->create();
    $bottom = Plugin::factory()->for($user)->create();
    $item = PlaylistItem::factory()->for($playlist)->for($top)->create();

    McpServer::actingAs($user)
        ->tool(UpdatePlaylistItemTool::class, ['id' => $item->id, 'layout' => '1Tx1B', 'recipe_ids' => [$top->id, $bottom->id]])
        ->assertOk();

    expect($item->refresh())
        ->getMashupLayoutType()->toBe('1Tx1B')
        ->getMashupPluginIds()->toBe([$top->id, $bottom->id]);
});

test('remove playlist item deletes the item but keeps the recipe', function (): void {
    $user = User::factory()->create();
    $recipe = Plugin::factory()->for($user)->create();
    $item = PlaylistItem::factory()->for(playlistFor($user))->for($recipe)->create();

    McpServer::actingAs($user)
        ->tool(RemovePlaylistItemTool::class, ['id' => $item->id])
        ->assertOk();

    expect(PlaylistItem::query()->find($item->id))->toBeNull()
        ->and($recipe->fresh())->not->toBeNull();
});

test('remove playlist item refuses another users item', function (): void {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $item = PlaylistItem::factory()->for(playlistFor($otherUser))->for(Plugin::factory()->for($otherUser))->create();

    McpServer::actingAs($user)
        ->tool(RemovePlaylistItemTool::class, ['id' => $item->id])
        ->assertHasErrors(['Playlist item not found.']);

    expect($item->fresh())->not->toBeNull();
});

test('delete playlist removes the playlist and its items', function (): void {
    $user = User::factory()->create();
    $playlist = playlistFor($user);
    $item = PlaylistItem::factory()->for($playlist)->for(Plugin::factory()->for($user))->create();

    McpServer::actingAs($user)
        ->tool(DeletePlaylistTool::class, ['id' => $playlist->id])
        ->assertOk();

    expect($playlist->fresh())->toBeNull()
        ->and($item->fresh())->toBeNull();
});

test('delete playlist refuses another users playlist', function (): void {
    $user = User::factory()->create();
    $playlist = playlistFor(User::factory()->create());

    McpServer::actingAs($user)
        ->tool(DeletePlaylistTool::class, ['id' => $playlist->id])
        ->assertHasErrors(['Playlist not found.']);

    expect($playlist->fresh())->not->toBeNull();
});
