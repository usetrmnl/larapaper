<?php

use App\Models\Device;
use App\Models\User;
use Bnussbau\EpaperPipeline\EpaperPipeline;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->device = Device::factory()->for($this->user)->create([
        'width' => 960,
        'height' => 540,
        'rotate' => 0,
        'image_format' => 'png',
        'maximum_compatibility' => false,
    ]);
    $this->catalogueUrl = 'https://builds.example/catalogue.json';
    $this->binaryUrl = 'https://builds.example/releases/v1.8.19/patched.bin';
    $this->binary = 'patched firmware image';
    $this->sha = hash('sha256', $this->binary);
    $this->build = [
        'status' => 'success',
        'files' => [
            ['name' => 'TRMNL_X_PAPERS3-patched-full-flash.bin', 'url' => 'https://builds.example/full.bin', 'sha256' => $this->sha],
            ['name' => 'TRMNL_X_PAPERS3-patched-application.bin', 'url' => $this->binaryUrl, 'sha256' => $this->sha],
        ],
    ];
    config(['services.trmnl.firmware_catalogue_url' => $this->catalogueUrl]);
    Http::preventStrayRequests();
    Storage::fake('public');
    EpaperPipeline::fake();
    $this->actingAs($this->user);
});

test('a device can install a release for its assigned build through the existing OTA response', function (): void {
    Http::fake([
        $this->catalogueUrl => Http::response([
            ['tag' => 'v1.8.19', 'targets' => [$this->build]],
            ['tag' => 'v1.8.18', 'targets' => [
                ['status' => 'success', 'files' => [
                    ['name' => 'TRMNL_X_PAPERS3-application.bin', 'url' => 'https://builds.example/stock.bin', 'sha256' => $this->sha],
                ]],
            ]],
        ]),
        $this->binaryUrl => Http::response($this->binary),
    ]);

    Livewire::test('devices.configure', ['device' => $this->device])
        ->set('firmware_target', 'TRMNL_X_PAPERS3-patched')
        ->call('updateDevice')
        ->assertHasNoErrors()
        ->call('prepareFirmwareUpdate', $this->device->id)
        ->assertSet('custom_firmware_versions', ['v1.8.19'])
        ->set('selected_custom_firmware', 'v1.8.18')
        ->call('updateFirmware', $this->device->id)
        ->assertHasErrors('selected_custom_firmware')
        ->set('selected_custom_firmware', 'v1.8.19')
        ->call('updateFirmware', $this->device->id)
        ->assertHasNoErrors();

    $disk = Storage::disk('public');
    $path = 'firmwares/custom/'.$this->sha.'.bin';
    expect($disk->get($path))->toBe($this->binary);

    $this->withHeaders(['id' => $this->device->mac_address, 'access-token' => $this->device->api_key])
        ->get('/api/display')
        ->assertOk()
        ->assertJsonPath('update_firmware', true)
        ->assertJsonPath('firmware_url', $disk->url($path));

    expect($this->device->fresh()->firmware_update_path)->toBeNull();
});

test('a firmware binary with a different checksum is never queued', function (): void {
    $this->device->update(['firmware_target' => 'TRMNL_X_PAPERS3-patched']);
    Http::fake([
        $this->catalogueUrl => Http::response([['tag' => 'v1.8.19', 'targets' => [$this->build]]]),
        $this->binaryUrl => Http::response('a different image'),
    ]);

    Livewire::test('devices.manage')
        ->set('selected_custom_firmware', 'v1.8.19')
        ->call('updateFirmware', $this->device->id)
        ->assertHasErrors('selected_custom_firmware');

    expect($this->device->fresh()->firmware_update_path)->toBeNull();
    Storage::disk('public')->assertMissing('firmwares/custom/'.$this->sha.'.bin');
});
