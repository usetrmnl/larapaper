<?php

declare(strict_types=1);

use App\Models\Device;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\Plugin;
use App\Services\ImageGenerationService;
use Bnussbau\EpaperPipeline\EpaperPipeline;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    EpaperPipeline::fake();
    Storage::fake('public');
    Storage::disk('public')->makeDirectory('images/generated');

    $this->device = Device::factory()->create([
        'proxy_cloud' => false,
        'special_function' => 'sleep',
    ]);
    $this->playlist = Playlist::factory()->create([
        'device_id' => $this->device->id,
        'is_active' => true,
        'weekdays' => null,
        'active_from' => null,
        'active_until' => null,
        'refresh_time' => 1200,
    ]);
});

function addPlaylistItem(Playlist $playlist, Plugin $plugin, int $order): PlaylistItem
{
    return PlaylistItem::factory()->create([
        'playlist_id' => $playlist->id,
        'plugin_id' => $plugin->id,
        'order' => $order,
        'is_active' => true,
        'last_displayed_at' => null,
    ]);
}

function addImageWebhook(Playlist $playlist, int $order = 1): Plugin
{
    $plugin = Plugin::factory()->imageWebhook()->create();
    addPlaylistItem($playlist, $plugin, $order);

    return $plugin;
}

function pushImage(Plugin $plugin, ?int $width = null): string
{
    // A width of its own makes it a different picture
    static $nextWidth = 800;

    test()->post("/api/plugins/{$plugin->uuid}/webhook", [
        'image' => UploadedFile::fake()->image('screen.png', $width ?? $nextWidth++, 480),
    ])->assertOk();

    return $plugin->fresh()->current_image;
}

function requestDisplay(Device $device, ?string $specialFunction = null): TestResponse
{
    // The playlist orders its items by when they were last shown, to the second
    test()->travel(1)->minutes();

    return test()->get('/api/display', [
        'id' => $device->mac_address,
        'access-token' => $device->api_key,
        'fw-version' => '1.8.22',
        ...($specialFunction !== null ? ['special_function' => $specialFunction] : []),
    ])->assertOk();
}

test('a request without a special function has no action', function (): void {
    pushImage(addImageWebhook($this->playlist));

    requestDisplay($this->device)->assertJsonMissingPath('action');
});

test('rewind returns the previous playlist item under the name the device cached it as', function (): void {
    pushImage(addImageWebhook($this->playlist, 1));
    pushImage(addImageWebhook($this->playlist, 2));
    pushImage(addImageWebhook($this->playlist, 3));

    $first = requestDisplay($this->device);
    requestDisplay($this->device);

    $rewind = requestDisplay($this->device, 'rewind')
        ->assertJsonPath('action', 'guest_mode')
        ->assertJsonPath('refresh_rate', 1200);

    expect($rewind->json('image_url'))->toBe($first->json('image_url'))
        ->and($rewind->json('filename'))->toBe($first->json('filename'));
});

test('rewind does not move the playlist and gives the same answer again', function (): void {
    pushImage(addImageWebhook($this->playlist, 1));
    pushImage(addImageWebhook($this->playlist, 2));
    $third = pushImage(addImageWebhook($this->playlist, 3));

    requestDisplay($this->device);
    requestDisplay($this->device);

    $rewind = requestDisplay($this->device, 'rewind')->json();

    expect(requestDisplay($this->device, 'rewind')->json())->toBe($rewind)
        ->and(requestDisplay($this->device)->json('image_url'))->toContain($third);
});

test('rewind returns an image that a newer upload to the same plugin replaced', function (): void {
    $plugin = addImageWebhook($this->playlist);
    addPlaylistItem($this->playlist, Plugin::factory()->create([
        'data_strategy' => 'static',
        'data_payload' => ['TRMNL_SKIP_DISPLAY' => true],
    ]), 2);

    // A new image follows each request, so the device is always one behind the plugin.
    $first = pushImage($plugin);
    requestDisplay($this->device);
    $second = pushImage($plugin);
    requestDisplay($this->device);
    $third = pushImage($plugin);

    expect(requestDisplay($this->device, 'rewind')->json('image_url'))->toContain($first)
        ->and(requestDisplay($this->device)->json('image_url'))->toContain($third)
        ->and(requestDisplay($this->device, 'rewind')->json('image_url'))->toContain($second);
});

test('the same picture under a new name is not a screen of its own', function (): void {
    $plugin = addImageWebhook($this->playlist);
    $first = pushImage($plugin, 700);
    requestDisplay($this->device);
    pushImage($plugin, 701);
    requestDisplay($this->device);
    $secondAgain = pushImage($plugin, 701);
    requestDisplay($this->device);

    expect(requestDisplay($this->device, 'true')->json('image_url'))->toContain($secondAgain)
        ->and(requestDisplay($this->device, 'rewind')->json('image_url'))->toContain($first);
});

test('rewind redraws the current screen when there is no previous one', function (): void {
    $image = pushImage(addImageWebhook($this->playlist));
    requestDisplay($this->device);
    requestDisplay($this->device);

    requestDisplay($this->device, 'rewind')
        ->assertJsonPath('action', 'guest_mode')
        ->assertJsonPath('image_url', Storage::disk('public')->url("images/generated/{$image}.png"));
});

test('rewind redraws the current screen when the previous image is gone', function (): void {
    $plugin = addImageWebhook($this->playlist);
    $first = pushImage($plugin);
    requestDisplay($this->device);
    $second = pushImage($plugin);
    requestDisplay($this->device);

    Storage::disk('public')->delete("images/generated/{$first}.png");

    expect(requestDisplay($this->device, 'rewind')->assertJsonPath('action', 'guest_mode')->json('image_url'))
        ->toContain($second);
});

test('rewind as the first request shows the next screen', function (): void {
    $image = pushImage(addImageWebhook($this->playlist));

    expect(requestDisplay($this->device, 'rewind')->assertJsonPath('action', 'guest_mode')->json('image_url'))
        ->toContain($image);
});

test('rewind stays on the sleep screen while the device is paused', function (): void {
    pushImage(addImageWebhook($this->playlist));
    requestDisplay($this->device);
    $this->device->update(['pause_until' => now()->addHour()]);

    $paused = requestDisplay($this->device)->json('filename');
    $rewind = requestDisplay($this->device, 'rewind')->assertJsonPath('action', 'guest_mode')->json('filename');

    // The same screen, whose image may have been rendered again
    expect(Str::beforeLast($rewind, '-'))->toBe(Str::beforeLast($paused, '-'));
});

test('the button runs the assigned function and keeps the current screen', function (string $function): void {
    $this->device->update(['special_function' => $function]);
    pushImage(addImageWebhook($this->playlist, 1));
    pushImage(addImageWebhook($this->playlist, 2));
    $current = requestDisplay($this->device);

    requestDisplay($this->device, 'true')
        ->assertJsonPath('action', $function)
        ->assertJsonPath('refresh_rate', 1200)
        ->assertJsonPath('filename', $current->json('filename'));
})->with(['sleep', 'add_wifi']);

test('a function the server does not support gets a normal answer', function (): void {
    pushImage(addImageWebhook($this->playlist));

    requestDisplay($this->device, 'identify')->assertJsonMissingPath('action');
});

test('cleanup keeps the images of the current and the previous screen only', function (): void {
    $plugin = addImageWebhook($this->playlist);
    $images = [];
    foreach (range(1, 3) as $ignored) {
        $images[] = pushImage($plugin);
        requestDisplay($this->device);
    }
    pushImage($plugin);

    ImageGenerationService::cleanupFolder();

    Storage::disk('public')->assertMissing("images/generated/{$images[0]}.png");
    Storage::disk('public')->assertExists("images/generated/{$images[1]}.png");
    Storage::disk('public')->assertExists("images/generated/{$images[2]}.png");
});
