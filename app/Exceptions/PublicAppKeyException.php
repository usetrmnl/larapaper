<?php

namespace App\Exceptions;

use Illuminate\Http\Response;
use RuntimeException;

class PublicAppKeyException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('LaraPaper is stopped: its APP_KEY is the public example key. On the server, run '
            .'"php artisan key:generate --force", "php artisan migrate --force" and "php artisan optimize", in that order.');
    }

    public function render(): Response
    {
        return response($this->getMessage(), 503, ['Content-Type' => 'text/plain']);
    }
}
