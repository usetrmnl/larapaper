<?php

declare(strict_types=1);

use App\Models\Plugin;
use App\Models\User;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->recipesDirectory = sys_get_temp_dir().'/recipes-import-'.uniqid();
    File::ensureDirectoryExists($this->recipesDirectory);
});

afterEach(function (): void {
    File::deleteDirectory($this->recipesDirectory);
});

/**
 * @param  array<string, string>  $files
 */
function writeRecipeZip(string $path, array $files): void
{
    $zip = new ZipArchive();
    $zip->open($path, ZipArchive::CREATE);

    foreach ($files as $name => $content) {
        $zip->addFromString($name, $content);
    }

    $zip->close();
}

test('dev recipes import command imports every zip in the directory', function (): void {
    $user = User::factory()->create();

    foreach (['1001' => 'Weather', '1002' => 'Calendar'] as $id => $name) {
        writeRecipeZip($this->recipesDirectory.'/'.$id.'.zip', [
            'src/settings.yml' => "id: {$id}\nname: {$name}\nstrategy: static\n",
            'src/full.liquid' => '<div>{{ name }}</div>',
        ]);
    }

    File::put($this->recipesDirectory.'/notes.txt', 'not a recipe');

    $this->artisan('dev:recipes:import', ['path' => $this->recipesDirectory, '--user' => $user->email])
        ->expectsOutput('Imported 2 of 2 recipe(s).')
        ->assertExitCode(0);

    expect(Plugin::where('user_id', $user->id)->pluck('name')->sort()->values()->all())
        ->toBe(['Calendar', 'Weather']);
});

test('dev recipes import command reports invalid archives and keeps importing', function (): void {
    $user = User::factory()->create();

    writeRecipeZip($this->recipesDirectory.'/valid.zip', [
        'src/settings.yml' => "name: Valid\nstrategy: static\n",
        'src/full.liquid' => '<div></div>',
    ]);
    writeRecipeZip($this->recipesDirectory.'/broken.zip', [
        'src/full.liquid' => '<div></div>',
    ]);

    $this->artisan('dev:recipes:import', ['path' => $this->recipesDirectory, '--user' => $user->id])
        ->expectsOutput('Imported 1 of 2 recipe(s).')
        ->expectsOutputToContain('broken.zip')
        ->assertExitCode(1);

    expect(Plugin::where('user_id', $user->id)->pluck('name')->all())->toBe(['Valid']);
});

test('dev recipes import command fails for a missing directory', function (): void {
    User::factory()->create();

    $this->artisan('dev:recipes:import', ['path' => $this->recipesDirectory.'/missing'])
        ->expectsOutput('Directory not found: '.$this->recipesDirectory.'/missing')
        ->assertExitCode(1);
});

test('dev recipes import command refuses to run in production', function (): void {
    $user = User::factory()->create();

    writeRecipeZip($this->recipesDirectory.'/recipe.zip', [
        'src/settings.yml' => "name: Recipe\nstrategy: static\n",
        'src/full.liquid' => '<div></div>',
    ]);

    app()->detectEnvironment(fn (): string => 'production');

    $this->artisan('dev:recipes:import', ['path' => $this->recipesDirectory])
        ->expectsOutput('This command can only be run in the local environment.')
        ->assertExitCode(1);

    expect(Plugin::where('user_id', $user->id)->exists())->toBeFalse();
});
