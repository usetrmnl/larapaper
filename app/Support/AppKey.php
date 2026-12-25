<?php

namespace App\Support;

use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Str;
use RuntimeException;

class AppKey
{
    /**
     * Shipped in .env.example and the Docker image up to 0.52.2, so anyone can sign with it.
     */
    public const string PUBLIC_KEY = 'base64:zzPXBQPlgn0NHwVBTVG0B//8P/PVwVnBp2gk0ZWR0+k=';

    /**
     * The owner's key, else the key generated for this install.
     */
    public static function resolve(?string $configuredKey): ?string
    {
        if (filled($configuredKey) && ! self::isPublic($configuredKey)) {
            return $configuredKey;
        }

        return self::generated() ?? $configuredKey;
    }

    public static function isPublic(?string $key): bool
    {
        return self::decode((string) $key) === self::decode(self::PUBLIC_KEY);
    }

    public static function decode(string $key): string
    {
        return base64_decode(Str::after($key, 'base64:'));
    }

    /**
     * Lives in the database volume, so it survives a recreated container.
     */
    public static function path(): string
    {
        return database_path('storage/app.key');
    }

    /**
     * Locked, so containers that start together on one volume end up with the same key.
     */
    public static function generate(): void
    {
        $previousUmask = umask(0077);
        $file = @fopen(self::path(), 'c+');
        umask($previousUmask);

        if ($file === false || ! flock($file, LOCK_EX)) {
            throw new RuntimeException('Cannot write the application key to '.self::path().'.');
        }

        if (mb_trim((string) stream_get_contents($file)) === '') {
            $key = 'base64:'.base64_encode(Encrypter::generateKey('AES-256-CBC'));

            if (fwrite($file, $key) !== mb_strlen($key) || ! fflush($file)) {
                throw new RuntimeException('Cannot write the application key to '.self::path().'.');
            }
        }

        fclose($file);
    }

    private static function generated(): ?string
    {
        return is_readable(self::path()) ? (mb_trim((string) file_get_contents(self::path())) ?: null) : null;
    }
}
