<?php

namespace App\Console\Commands;

use App\Support\AppKey;
use Illuminate\Console\Command;

class AppKeyEnsureCommand extends Command
{
    protected $signature = 'app-key:ensure';

    protected $description = 'Generate an application key for a container that was started without one of its own';

    public function handle(): int
    {
        $key = config('app.key');

        if (filled($key) && ! AppKey::isPublic($key)) {
            return self::SUCCESS;
        }

        if ($this->databaseOutlivesGeneratedKey()) {
            $this->error('LaraPaper needs an APP_KEY. Generate one with: echo "base64:$(openssl rand -base64 32)"');
            $this->error('Set it as APP_KEY in the container environment, or mount a volume at '.dirname(AppKey::path()).'.');

            return self::FAILURE;
        }

        AppKey::generate();

        $this->info('No private APP_KEY was set. This install now uses its own random key in '.AppKey::path().'.');

        return self::SUCCESS;
    }

    /**
     * True when a recreated container would lose the key but keep data encrypted with it.
     */
    private function databaseOutlivesGeneratedKey(): bool
    {
        if ($this->isMounted(dirname(AppKey::path()))) {
            return false;
        }

        if (config('database.default') !== 'sqlite') {
            return true;
        }

        $database = (string) config('database.connections.sqlite.database');

        return $this->isMounted($database) || $this->isMounted(base_path($database));
    }

    private function isMounted(string $path): bool
    {
        return file_exists($path) && stat($path)['dev'] !== stat(base_path())['dev'];
    }
}
