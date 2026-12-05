<?php

declare(strict_types=1);

use App\Models\Plugin;
use App\Models\User;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->stateDirectory = sys_get_temp_dir().'/recipe-state-import-'.uniqid();
    File::ensureDirectoryExists($this->stateDirectory);
});

afterEach(function (): void {
    File::deleteDirectory($this->stateDirectory);
});

/**
 * @param  array<string, mixed>  $document
 */
function writeRecipeStateJson(string $path, array $document): void
{
    File::ensureDirectoryExists(dirname($path));
    File::put(
        $path,
        json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL,
    );
}

test('dev recipe tester state import command applies files to installed plugins', function (): void {
    $user = User::factory()->create();

    $plugin = Plugin::factory()->create([
        'user_id' => $user->id,
        'trmnlp_id' => 'weather',
        'configuration' => ['city' => 'Old'],
        'data_payload' => null,
        'data_strategy' => 'polling',
    ]);

    writeRecipeStateJson($this->stateDirectory.'/weather/configuration.json', ['city' => 'Berlin']);
    writeRecipeStateJson($this->stateDirectory.'/weather/data_payload.json', ['temp' => 21]);
    writeRecipeStateJson($this->stateDirectory.'/missing/configuration.json', ['city' => 'Nowhere']);

    $this->artisan('dev:recipe-tester:state:import', ['--path' => $this->stateDirectory])
        ->expectsOutputToContain('No installed plugin found for trmnlp_id "missing".')
        ->expectsOutput('Imported recipe state for 1 of 2 directory(ies).')
        ->assertExitCode(0);

    $plugin->refresh();

    expect($plugin->configuration)->toBe(['city' => 'Berlin'])
        ->and($plugin->data_payload)->toBe(['temp' => 21])
        ->and($plugin->data_payload_updated_at)->not->toBeNull()
        ->and($plugin->data_strategy)->toBe('polling');
});

test('dev recipe tester state import command sets static strategy when importing a payload with --static', function (): void {
    $user = User::factory()->create();

    $plugin = Plugin::factory()->create([
        'user_id' => $user->id,
        'trmnlp_id' => 'weather',
        'configuration' => null,
        'data_payload' => null,
        'data_strategy' => 'polling',
    ]);

    writeRecipeStateJson($this->stateDirectory.'/weather/data_payload.json', ['temp' => 21]);

    $this->artisan('dev:recipe-tester:state:import', ['--path' => $this->stateDirectory, '--static' => true])
        ->expectsOutput('Imported recipe state for 1 of 1 directory(ies).')
        ->assertExitCode(0);

    expect($plugin->fresh()->data_strategy)->toBe('static')
        ->and($plugin->fresh()->data_payload)->toBe(['temp' => 21]);
});

test('dev recipe tester state import command leaves strategy unchanged for configuration-only --static imports', function (): void {
    $user = User::factory()->create();

    $plugin = Plugin::factory()->create([
        'user_id' => $user->id,
        'trmnlp_id' => 'weather',
        'configuration' => null,
        'data_payload' => null,
        'data_strategy' => 'polling',
    ]);

    writeRecipeStateJson($this->stateDirectory.'/weather/configuration.json', ['city' => 'Berlin']);

    $this->artisan('dev:recipe-tester:state:import', ['--path' => $this->stateDirectory, '--static' => true])
        ->expectsOutput('Imported recipe state for 1 of 1 directory(ies).')
        ->assertExitCode(0);

    expect($plugin->fresh()->data_strategy)->toBe('polling')
        ->and($plugin->fresh()->configuration)->toBe(['city' => 'Berlin']);
});

test('dev recipe tester state import command reports invalid json', function (): void {
    $user = User::factory()->create();

    Plugin::factory()->create([
        'user_id' => $user->id,
        'trmnlp_id' => 'weather',
    ]);

    File::ensureDirectoryExists($this->stateDirectory.'/weather');
    File::put($this->stateDirectory.'/weather/configuration.json', '{invalid');

    $this->artisan('dev:recipe-tester:state:import', ['--path' => $this->stateDirectory])
        ->expectsOutput('Imported recipe state for 0 of 1 directory(ies).')
        ->expectsOutputToContain('weather')
        ->assertExitCode(1);
});

test('dev recipe tester state import command refuses to run in production', function (): void {
    $user = User::factory()->create();

    $plugin = Plugin::factory()->create([
        'user_id' => $user->id,
        'trmnlp_id' => 'weather',
        'configuration' => null,
    ]);

    writeRecipeStateJson($this->stateDirectory.'/weather/configuration.json', ['city' => 'Berlin']);

    app()->detectEnvironment(fn (): string => 'production');

    $this->artisan('dev:recipe-tester:state:import', ['--path' => $this->stateDirectory])
        ->expectsOutput('This command can only be run in the local environment.')
        ->assertExitCode(1);

    expect($plugin->fresh()->configuration)->toBeNull();
});
