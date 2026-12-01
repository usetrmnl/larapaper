<?php

use App\Models\Device;

beforeEach(function (): void {
    config([
        'app.url' => 'https://larapaper.example.com',
        'filesystems.disks.public.url' => 'https://larapaper.example.com/storage',
    ]);
});

function fetchDisplayImageUrl(array $headers = []): ?string
{
    $device = Device::factory()->create();

    return test()->withHeaders([
        'id' => $device->mac_address,
        'access-token' => $device->api_key,
        ...$headers,
    ])->get('http://192.168.1.10:4567/api/display')->assertOk()->json('image_url');
}

it('builds image URLs from the address the device used', function (): void {
    $imageUrl = fetchDisplayImageUrl();

    expect($imageUrl)->toBe('http://192.168.1.10:4567/storage/images/setup-logo.bmp');
});

it('builds image URLs from the forwarded address of a trusted proxy', function (): void {
    config(['trustedproxy.proxies' => ['127.0.0.1']]);

    $imageUrl = fetchDisplayImageUrl([
        'X-Forwarded-Proto' => 'https',
        'X-Forwarded-Host' => 'ha.example.com',
        'X-Forwarded-Port' => '443',
        'X-Forwarded-Prefix' => '/larapaper',
    ]);

    expect($imageUrl)->toBe('https://ha.example.com/larapaper/storage/images/setup-logo.bmp');
});

it('ignores forwarded addresses from an untrusted client', function (): void {
    config(['trustedproxy.proxies' => []]);

    $imageUrl = fetchDisplayImageUrl([
        'X-Forwarded-Host' => 'evil.example.com',
        'X-Forwarded-Prefix' => '/larapaper',
    ]);

    expect($imageUrl)->toBe('http://192.168.1.10:4567/storage/images/setup-logo.bmp');
});

it('keeps the URL of an s3 public disk', function (): void {
    config([
        'filesystems.disks.public.driver' => 's3',
        'filesystems.disks.public.url' => 'https://s3.amazonaws.com/my-bucket',
    ]);

    $this->get('http://192.168.1.10:4567/up')->assertOk();

    expect(config('filesystems.disks.public.url'))->toBe('https://s3.amazonaws.com/my-bucket');
});
