<?php

use App\Exceptions\PublicAppKeyException;
use App\Support\AppKey;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const array COLUMNS = ['two_factor_secret', 'two_factor_recovery_codes'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $publicEncrypter = new Encrypter(AppKey::decode(AppKey::PUBLIC_KEY), config('app.cipher'));

        foreach (DB::table('users')->get(['id', ...self::COLUMNS]) as $user) {
            $reencrypted = [];

            foreach (self::COLUMNS as $column) {
                try {
                    $value = $publicEncrypter->decryptString((string) $user->{$column});
                } catch (DecryptException) {
                    continue;
                }

                throw_if(AppKey::isPublic(config('app.key')), PublicAppKeyException::class);

                $reencrypted[$column] = Crypt::encryptString($value);
            }

            if ($reencrypted !== []) {
                DB::table('users')->where('id', $user->id)->update($reencrypted);
            }
        }
    }
};
