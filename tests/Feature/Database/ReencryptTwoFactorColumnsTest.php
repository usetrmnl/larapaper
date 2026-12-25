<?php

declare(strict_types=1);

use App\Exceptions\PublicAppKeyException;
use App\Models\User;
use App\Support\AppKey;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;

function runReencryption(): void
{
    (require database_path('migrations/2026_12_25_000000_reencrypt_two_factor_columns_from_public_app_key.php'))->up();
}

function twoFactorColumns(User $user): array
{
    return (array) DB::table('users')->where('id', $user->id)->first(['two_factor_secret', 'two_factor_recovery_codes']);
}

/** A user whose two-factor data was saved while the public key was in use. */
function userOnPublicKey(): User
{
    $encrypter = new Encrypter(AppKey::decode(AppKey::PUBLIC_KEY), 'AES-256-CBC');
    $user = User::factory()->create();

    DB::table('users')->where('id', $user->id)->update([
        'two_factor_secret' => $encrypter->encrypt('SECRET'),
        'two_factor_recovery_codes' => $encrypter->encrypt(json_encode(['code-1'])),
    ]);

    return $user;
}

test('two-factor data saved with the public key is readable with the current key', function (): void {
    $user = userOnPublicKey();
    runReencryption();

    expect(decrypt($user->fresh()->two_factor_secret))->toBe('SECRET')
        ->and($user->fresh()->recoveryCodes())->toBe(['code-1']);
});

test('a second run changes nothing', function (): void {
    $user = userOnPublicKey();
    runReencryption();
    $columns = twoFactorColumns($user);
    runReencryption();

    expect(twoFactorColumns($user))->toBe($columns);
});

test('a run finishes what an interrupted one left', function (): void {
    [$done, $left] = [userOnPublicKey(), userOnPublicKey()];
    DB::table('users')->where('id', $done->id)->update(['two_factor_secret' => encrypt('SECRET')]);
    runReencryption();

    expect(decrypt($done->fresh()->two_factor_secret))->toBe('SECRET')
        ->and(decrypt($left->fresh()->two_factor_secret))->toBe('SECRET');
});

test('data saved with another key and users without two-factor stay as they are', function (): void {
    $users = [User::factory()->create(), User::factory()->withTwoFactor()->create()];
    $columns = array_map(twoFactorColumns(...), $users);
    runReencryption();

    expect(array_map(twoFactorColumns(...), $users))->toBe($columns);
});

test('the migration stays pending while the public key is still in use', function (): void {
    userOnPublicKey();
    config(['app.key' => AppKey::PUBLIC_KEY]);

    expect(fn () => runReencryption())->toThrow(PublicAppKeyException::class);
});
