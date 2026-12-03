<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PluginImportService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use SplFileInfo;
use Throwable;

#[Signature('dev:recipes:import {path : Directory containing recipe ZIP archives} {--user= : ID or email of the user that receives the recipes (defaults to the first user)}')]
#[Description('Import every recipe ZIP archive found in a directory')]
final class DevRecipesImportCommand extends Command
{
    public function handle(PluginImportService $importer): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('This command can only be run in the local environment.');

            return self::FAILURE;
        }

        $directory = (string) $this->argument('path');

        if (! File::isDirectory($directory)) {
            $this->error('Directory not found: '.$directory);

            return self::FAILURE;
        }

        $user = $this->resolveUser();

        if (! $user instanceof User) {
            $this->error('User not found.');

            return self::FAILURE;
        }

        $zipPaths = collect(File::files($directory))
            ->filter(fn (SplFileInfo $file): bool => mb_strtolower($file->getExtension()) === 'zip')
            ->map(fn (SplFileInfo $file): string => $file->getPathname())
            ->sort(SORT_NATURAL)
            ->values();

        if ($zipPaths->isEmpty()) {
            $this->warn('No ZIP files found in '.$directory.'.');

            return self::SUCCESS;
        }

        $this->info('Importing '.$zipPaths->count().' recipe(s) for '.$user->email.'...');

        $failures = [];

        $this->withProgressBar($zipPaths, function (string $zipPath) use ($importer, $user, &$failures): void {
            try {
                $importer->importFromZip(
                    new UploadedFile($zipPath, basename($zipPath), 'application/zip', null, true),
                    $user,
                );
            } catch (Throwable $exception) {
                $failures[] = [basename($zipPath), $exception->getMessage()];
            }
        });

        $this->newLine(2);

        $importedCount = $zipPaths->count() - count($failures);
        $this->info('Imported '.$importedCount.' of '.$zipPaths->count().' recipe(s).');

        if ($failures !== []) {
            $this->table(['File', 'Error'], $failures);

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function resolveUser(): ?User
    {
        $identifier = $this->option('user');

        if (! is_string($identifier) || $identifier === '') {
            return User::query()->orderBy('id')->first();
        }

        return User::query()
            ->where(is_numeric($identifier) ? 'id' : 'email', $identifier)
            ->first();
    }
}
