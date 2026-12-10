<?php

declare(strict_types=1);

namespace App\Mcp\Servers;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Local stdio variant of the MCP server that acts as the first user, since stdio has no authentication.
 */
class LocalMcpServer extends McpServer
{
    /**
     * @throws RuntimeException When the application is not running in the local environment.
     */
    protected function boot(): void
    {
        if (! app()->isLocal()) {
            throw new RuntimeException('The local MCP server can only be used in the local environment.');
        }

        parent::boot();

        $user = User::query()->oldest('id')->first();

        if ($user !== null) {
            Auth::setUser($user);
        }
    }
}
