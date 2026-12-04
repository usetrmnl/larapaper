<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Builds the local public disk's URL from the current request instead of APP_URL,
 * like every other URL on the page (ASSET_URL still applies).
 *
 * Screen images then use the address each client reached LaraPaper on: the browser
 * gets the HTTPS name (and sub-path) it opened, a device the LAN address it polls.
 * It runs after TrustProxies, so forwarded scheme, host and prefix apply.
 */
class UsePublicStorageUrlFromRequest
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (config('filesystems.disks.public.driver') === 'local') {
            config(['filesystems.disks.public.url' => asset('storage')]);
        }

        return $next($request);
    }
}
