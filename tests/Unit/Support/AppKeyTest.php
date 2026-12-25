<?php

declare(strict_types=1);

use App\Exceptions\PublicAppKeyException;
use App\Providers\AppServiceProvider;
use App\Support\AppKey;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Request;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Mechanisms\HandleComponents\Checksum;

beforeEach(function (): void {
    $this->databasePath = sys_get_temp_dir().'/app-key-'.Str::random(8);
    File::makeDirectory($this->databasePath.'/storage', recursive: true);
    app()->useDatabasePath($this->databasePath);
});

afterEach(function (): void {
    File::deleteDirectory($this->databasePath);
});

function ownKey(): string
{
    return 'base64:'.base64_encode(Encrypter::generateKey('AES-256-CBC'));
}

/** Load config/app.php as the application does on boot. */
function appConfigWithEnvironment(array $variables): array
{
    foreach ($variables as $name => $value) {
        Env::getRepository()->set($name, $value);
    }

    return require base_path('config/app.php');
}

/** Boot the encrypter and URL signer on the given keys. */
function useAppKeys(string $key, array $previousKeys): void
{
    config(['app.key' => $key, 'app.previous_keys' => $previousKeys]);
    app()->forgetInstance('encrypter');
    Crypt::clearResolvedInstance('encrypter');
}

function publicKeySignedRequest(): Request
{
    $url = 'http://localhost/verify?expires='.now()->addHour()->getTimestamp();

    return Request::create($url.'&signature='.hash_hmac('sha256', $url, AppKey::PUBLIC_KEY));
}

test('example environment files hold no key', function (string $file): void {
    expect(file_get_contents(base_path($file)))->toMatch('/^APP_KEY=$/m');
})->with(['.env.example', '.env.example.local']);

test('an own key wins over a generated one', function (): void {
    AppKey::generate();
    $key = ownKey();

    expect(AppKey::resolve($key))->toBe($key);
});

test('a missing, empty or public key is replaced by the generated one', function (?string $configuredKey): void {
    AppKey::generate();

    expect(AppKey::resolve($configuredKey))->toBe(file_get_contents(AppKey::path()));
})->with([null, '', AppKey::PUBLIC_KEY]);

test('the public key is recognized in every spelling Laravel would accept', function (string $key): void {
    expect(AppKey::isPublic($key))->toBeTrue();
})->with([AppKey::PUBLIC_KEY, AppKey::PUBLIC_KEY.' ', mb_rtrim(AppKey::PUBLIC_KEY, '=')]);

test('a missing or other key is not the public one', function (?string $key): void {
    expect(AppKey::isPublic($key))->toBeFalse();
})->with([null, '', fn (): string => ownKey()]);

test('the generated key is only readable by its owner', function (): void {
    AppKey::generate();

    expect(fileperms(AppKey::path()) & 0777)->toBe(0600);
});

test('the generated key is usable and kept on a second run', function (): void {
    AppKey::generate();
    $key = file_get_contents(AppKey::path());
    AppKey::generate();

    expect(file_get_contents(AppKey::path()))->toBe($key)
        ->and(mb_strlen(AppKey::decode($key), '8bit'))->toBe(32);
});

test('generation finishes an empty key file left by an interrupted run', function (): void {
    touch(AppKey::path());
    AppKey::generate();

    expect(file_get_contents(AppKey::path()))->toStartWith('base64:');
});

test('generation fails when the key cannot be written', function (): void {
    File::deleteDirectory($this->databasePath);

    expect(fn () => AppKey::generate())->toThrow(RuntimeException::class);
});

test('the public key is dropped from the previous keys', function (): void {
    $old = ownKey();

    $config = appConfigWithEnvironment(['APP_PREVIOUS_KEYS' => $old.','.AppKey::PUBLIC_KEY]);
    Env::getRepository()->clear('APP_PREVIOUS_KEYS');

    expect($config['previous_keys'])->toBe([$old]);
});

test('the application config replaces the public key with the generated one', function (): void {
    AppKey::generate();

    $config = appConfigWithEnvironment(['APP_KEY' => AppKey::PUBLIC_KEY]);
    Env::getRepository()->clear('APP_KEY');

    expect($config['key'])->toBe(file_get_contents(AppKey::path()));
});

test('laravel accepts a previous key for signed urls', function (): void {
    useAppKeys(ownKey(), [AppKey::PUBLIC_KEY]);

    expect(URL::hasValidSignature(publicKeySignedRequest()))->toBeTrue();
});

test('a url signed with the public key is refused on a private key', function (): void {
    useAppKeys(ownKey(), []);

    expect(URL::hasValidSignature(publicKeySignedRequest()))->toBeFalse();
});

test('livewire signs its state with the current key only', function (): void {
    $key = ownKey();
    useAppKeys($key, [AppKey::PUBLIC_KEY]);
    $snapshot = ['data' => [], 'memo' => ['name' => 'example']];

    expect(Checksum::generate($snapshot))
        ->toBe(hash_hmac('sha256', json_encode($snapshot), AppKey::decode($key)));
});

test('web requests are refused on the public key', function (): void {
    config(['app.key' => AppKey::PUBLIC_KEY]);
    (fn (): bool => $this->isRunningInConsole = false)->call(app());

    expect(fn () => (new AppServiceProvider(app()))->boot())->toThrow(PublicAppKeyException::class);
});

test('the refusal tells the owner how to fix it', function (): void {
    $response = (new PublicAppKeyException)->render();

    expect($response->getStatusCode())->toBe(503)
        ->and($response->getContent())->toContain('php artisan key:generate --force');
});
