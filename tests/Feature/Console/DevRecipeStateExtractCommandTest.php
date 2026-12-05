<?php

declare(strict_types=1);

use App\Models\Plugin;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->stateDirectory = sys_get_temp_dir().'/recipe-state-extract-'.uniqid();
});

afterEach(function (): void {
    File::deleteDirectory($this->stateDirectory);
});

test('dev recipe tester state export command writes qualifying configuration and payload files', function (): void {
    $user = User::factory()->create();

    Plugin::factory()->create([
        'user_id' => $user->id,
        'trmnlp_id' => 'weather',
        'configuration' => ['city' => 'Berlin'],
        'data_payload' => ['temp' => 18],
    ]);

    Plugin::factory()->create([
        'user_id' => $user->id,
        'trmnlp_id' => 'calendar',
        'configuration' => [],
        'data_payload' => ['events' => []],
    ]);

    Plugin::factory()->create([
        'user_id' => $user->id,
        'trmnlp_id' => null,
        'configuration' => ['ignored' => true],
        'data_payload' => ['ignored' => true],
    ]);

    Plugin::factory()->create([
        'user_id' => $user->id,
        'trmnlp_id' => 'empty',
        'configuration' => null,
        'data_payload' => null,
    ]);

    Plugin::factory()->create([
        'user_id' => $user->id,
        'trmnlp_id' => 'broken',
        'configuration' => null,
        'data_payload' => ['error' => 'Failed to parse response'],
    ]);

    $this->artisan('dev:recipe-tester:state:export', ['--path' => $this->stateDirectory])
        ->expectsOutput('Extracted recipe state for 2 plugin(s) into '.$this->stateDirectory.'.')
        ->assertExitCode(0);

    expect(json_decode((string) file_get_contents($this->stateDirectory.'/weather/configuration.json'), true))
        ->toBe(['city' => 'Berlin'])
        ->and(json_decode((string) file_get_contents($this->stateDirectory.'/weather/data_payload.json'), true))
        ->toBe(['temp' => 18])
        ->and(file_exists($this->stateDirectory.'/calendar/configuration.json'))->toBeFalse()
        ->and(json_decode((string) file_get_contents($this->stateDirectory.'/calendar/data_payload.json'), true))
        ->toBe(['events' => []])
        ->and(file_exists($this->stateDirectory.'/empty'))->toBeFalse()
        ->and(file_exists($this->stateDirectory.'/broken'))->toBeFalse();
});

test('dev recipe tester state export command refuses to run in production', function (): void {
    $user = User::factory()->create();

    Plugin::factory()->create([
        'user_id' => $user->id,
        'trmnlp_id' => 'weather',
        'configuration' => ['city' => 'Berlin'],
    ]);

    app()->detectEnvironment(fn (): string => 'production');

    $this->artisan('dev:recipe-tester:state:export', ['--path' => $this->stateDirectory])
        ->expectsOutput('This command can only be run in the local environment.')
        ->assertExitCode(1);

    expect(file_exists($this->stateDirectory.'/weather/configuration.json'))->toBeFalse();
});

test('dev recipe tester state export command defaults to private local disk path', function (): void {
    $user = User::factory()->create();
    $defaultDirectory = Storage::disk('local')->path('recipe-tester/state');

    Plugin::factory()->create([
        'user_id' => $user->id,
        'trmnlp_id' => 'weather',
        'configuration' => ['city' => 'Berlin'],
        'data_payload' => null,
    ]);

    $this->artisan('dev:recipe-tester:state:export')
        ->expectsOutput('Extracted recipe state for 1 plugin(s) into '.$defaultDirectory.'.')
        ->assertExitCode(0);

    expect(json_decode((string) file_get_contents($defaultDirectory.'/weather/configuration.json'), true))
        ->toBe(['city' => 'Berlin']);

    File::deleteDirectory($defaultDirectory);
});
