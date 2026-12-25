<?php

declare(strict_types=1);

use App\Support\AppKey;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->databasePath = sys_get_temp_dir().'/app-key-'.Str::random(8);
    File::makeDirectory($this->databasePath.'/storage', recursive: true);
    app()->useDatabasePath($this->databasePath);
});

afterEach(function (): void {
    File::deleteDirectory($this->databasePath);
});

test('app key ensure generates a key when none or the public one is set', function (?string $key): void {
    config(['app.key' => $key]);

    $this->artisan('app-key:ensure')->assertExitCode(0);

    expect(file_exists(AppKey::path()))->toBeTrue();
})->with([null, '', AppKey::PUBLIC_KEY]);

test('app key ensure leaves an own key alone', function (): void {
    config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);

    $this->artisan('app-key:ensure')->assertExitCode(0);

    expect(file_exists(AppKey::path()))->toBeFalse();
});

test('app key ensure stops when an external database would outlive the key', function (): void {
    // Same filesystem as the application, like a container without a volume
    app()->useDatabasePath(base_path('storage/framework/testing'));
    $connection = config('database.default');
    config(['app.key' => null, 'database.default' => 'mysql']);

    $exitCode = Artisan::call('app-key:ensure');
    config(['database.default' => $connection]);

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('LaraPaper needs an APP_KEY');
});
