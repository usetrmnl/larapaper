<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class FirmwareCatalogue
{
    /** @return array<string, array{url: string, sha256: string}> */
    public function releases(string $target, bool $refresh = false): array
    {
        $url = config('services.trmnl.firmware_catalogue_url');
        if (! $url) {
            return [];
        }

        $key = 'firmware-catalogue:'.hash('sha256', $url);
        if ($refresh) {
            Cache::forget($key);
        }

        $catalogue = Cache::remember($key, now()->addHour(), function () use ($url) {
            $catalogue = Http::timeout(10)->get($url)->throw()->json();
            if (! is_array($catalogue) || ! array_is_list($catalogue)) {
                throw new RuntimeException('Invalid firmware catalogue.');
            }

            return $catalogue;
        });

        $releases = [];
        foreach ($catalogue as $release) {
            foreach ($release['targets'] ?? [] as $build) {
                if (($build['status'] ?? null) !== 'success') {
                    continue;
                }

                foreach ($build['files'] ?? [] as $file) {
                    if (($file['name'] ?? null) === $target.'-application.bin'
                        && preg_match('/^[a-f0-9]{64}$/D', $file['sha256'] ?? '')
                        && parse_url($file['url'] ?? '', PHP_URL_SCHEME) === 'https') {
                        $releases[$release['tag']] = ['url' => $file['url'], 'sha256' => $file['sha256']];
                    }
                }
            }
        }

        return $releases;
    }

    /** @param array{url: string, sha256: string} $release */
    public function cacheBinary(array $release): string
    {
        $disk = Storage::disk('public');
        $path = 'firmwares/custom/'.$release['sha256'].'.bin';
        if ($disk->exists($path)) {
            return $path;
        }

        $binary = Http::timeout(30)->get($release['url'])->throw()->body();
        if (hash('sha256', $binary) !== $release['sha256']) {
            throw new RuntimeException('Firmware checksum mismatch.');
        }

        if (! $disk->put($path, $binary)) {
            throw new RuntimeException('Could not cache the firmware.');
        }

        return $path;
    }
}
