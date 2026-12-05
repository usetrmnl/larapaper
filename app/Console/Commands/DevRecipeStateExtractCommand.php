<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Plugin;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

#[Signature('dev:recipe-tester:state:export {--path= : Directory where recipe-tester/state/{trmnlp_id} folders are written}')]
#[Description('Export plugin configuration and data payloads into local recipe-tester state directories')]
final class DevRecipeStateExtractCommand extends Command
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

        File::ensureDirectoryExists($directory);

        $plugins = Plugin::query()
            ->whereNotNull('trmnlp_id')
            ->orderBy('id')
            ->get();

        $writtenByTrmnlpId = [];
        $extracted = 0;

        foreach ($plugins as $plugin) {
            $trmnlpId = (string) $plugin->trmnlp_id;

            if (isset($writtenByTrmnlpId[$trmnlpId])) {
                $this->warn("Duplicate trmnlp_id \"{$trmnlpId}\"; using plugin #{$plugin->id}.");
            }

            $pluginDirectory = $directory.'/'.$trmnlpId;
            $wroteConfiguration = $this->writeConfiguration($pluginDirectory, $plugin->configuration);
            $wrotePayload = $this->writeDataPayload($pluginDirectory, $plugin->data_payload);

            if (! $wroteConfiguration && ! $wrotePayload) {
                continue;
            }

            $writtenByTrmnlpId[$trmnlpId] = true;
            ++$extracted;
        }

        $this->info('Extracted recipe state for '.$extracted.' plugin(s) into '.$directory.'.');

        return self::SUCCESS;
    }

    private function writeConfiguration(string $pluginDirectory, mixed $configuration): bool
    {
        if (! is_array($configuration) || $configuration === []) {
            return false;
        }

        File::ensureDirectoryExists($pluginDirectory);
        $this->writeJson($pluginDirectory.'/configuration.json', $configuration);

        return true;
    }

    private function writeDataPayload(string $pluginDirectory, mixed $dataPayload): bool
    {
        if ($dataPayload === null || $this->isErrorOnlyPayload($dataPayload)) {
            return false;
        }

        File::ensureDirectoryExists($pluginDirectory);
        $this->writeJson($pluginDirectory.'/data_payload.json', $dataPayload);

        return true;
    }

    private function isErrorOnlyPayload(mixed $dataPayload): bool
    {
        return is_array($dataPayload)
            && count($dataPayload) === 1
            && array_key_exists('error', $dataPayload);
    }

    private function writeJson(string $path, mixed $document): void
    {
        $encoded = json_encode(
            $document,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );

        File::put($path, $encoded.PHP_EOL);
    }
}
