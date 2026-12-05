<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Plugin;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use JsonException;
use SplFileInfo;
use Throwable;

#[Signature('dev:recipe-tester:state:import {--path= : Directory containing recipe-tester/state/{trmnlp_id} folders} {--static : Set data_strategy to static when importing a data payload}')]
#[Description('Import local recipe-tester state configuration and data payloads onto installed plugins')]
final class DevRecipeStateImportCommand extends Command
{
    public function handle(): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('This command can only be run in the local environment.');

            return self::FAILURE;
        }

        $path = $this->option('path');
        $directory = is_string($path) && $path !== ''
            ? $path
            : Storage::disk('local')->path('recipe-tester/state');

        if (! File::isDirectory($directory)) {
            $this->error('Directory not found: '.$directory);

            return self::FAILURE;
        }

        $stateDirectories = collect(File::directories($directory))
            ->map(fn (string $path): SplFileInfo => new SplFileInfo($path))
            ->sortBy(fn (SplFileInfo $dir): string => $dir->getFilename(), SORT_NATURAL)
            ->values();

        if ($stateDirectories->isEmpty()) {
            $this->warn('No recipe-tester state directories found in '.$directory.'.');

            return self::SUCCESS;
        }

        $setStatic = (bool) $this->option('static');
        $imported = 0;
        $failures = [];

        foreach ($stateDirectories as $stateDirectory) {
            $trmnlpId = $stateDirectory->getFilename();
            $pluginDirectory = $stateDirectory->getPathname();

            try {
                $attributes = $this->attributesFromDirectory($pluginDirectory, $setStatic);
            } catch (Throwable $exception) {
                $failures[] = [$trmnlpId, $exception->getMessage()];

                continue;
            }

            if ($attributes === []) {
                $this->warn("No configuration.json or data_payload.json found for \"{$trmnlpId}\".");

                continue;
            }

            $plugins = Plugin::query()->where('trmnlp_id', $trmnlpId)->get();

            if ($plugins->isEmpty()) {
                $this->warn("No installed plugin found for trmnlp_id \"{$trmnlpId}\".");

                continue;
            }

            foreach ($plugins as $plugin) {
                $plugin->update($attributes);
            }

            ++$imported;
        }

        $this->info('Imported recipe state for '.$imported.' of '.$stateDirectories->count().' directory(ies).');

        if ($failures !== []) {
            $this->table(['trmnlp_id', 'Error'], $failures);

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>
     */
    private function attributesFromDirectory(string $pluginDirectory, bool $setStatic): array
    {
        $attributes = [];
        $importedPayload = false;

        $configurationPath = $pluginDirectory.'/configuration.json';
        if (File::exists($configurationPath)) {
            $attributes['configuration'] = $this->decodeJsonFile($configurationPath);
        }

        $payloadPath = $pluginDirectory.'/data_payload.json';
        if (File::exists($payloadPath)) {
            $attributes['data_payload'] = $this->decodeJsonFile($payloadPath);
            $attributes['data_payload_updated_at'] = now();
            $importedPayload = true;
        }

        if ($setStatic && $importedPayload) {
            $attributes['data_strategy'] = 'static';
        }

        return $attributes;
    }

    private function decodeJsonFile(string $path): mixed
    {
        $contents = File::get($path);

        try {
            return json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new JsonException(basename($path).': '.$exception->getMessage(), previous: $exception);
        }
    }
}
