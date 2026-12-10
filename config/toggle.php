<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Driver
    |--------------------------------------------------------------------------
    |
    | This option controls the default toggle driver. Supported: "config", "database"
    |
    | When set to "database", the package will check the database first,
    | then fall back to config if the flag is not found in the database.
    |
    */

    'driver' => env('TOGGLE_DRIVER', 'database'),

    /*
    |--------------------------------------------------------------------------
    | Default Value Behavior
    |--------------------------------------------------------------------------
    |
    | This option controls what happens when a flag is not defined anywhere.
    |
    | Supported: "false" (return false), "true" (return true), "exception" (throw)
    |
    */

    'default' => env('TOGGLE_DEFAULT', 'false'),

    /*
    |--------------------------------------------------------------------------
    | Cache Settings
    |--------------------------------------------------------------------------
    |
    | Toggle values are cached for performance. Configure the cache store
    | and TTL (time-to-live) in seconds here.
    |
    */

    'cache' => [
        'enabled' => env('TOGGLE_CACHE_ENABLED', true),
        'store' => env('TOGGLE_CACHE_STORE', null), // null = default cache store
        'ttl' => env('TOGGLE_CACHE_TTL', 3600), // 1 hour
        'prefix' => 'toggle:',
    ],

    /*
    |--------------------------------------------------------------------------
    | Database Table
    |--------------------------------------------------------------------------
    |
    | The table name used when the database driver is enabled.
    |
    */

    'table' => 'toggles',

    /*
    |--------------------------------------------------------------------------
    | Feature Flags (Config-driven)
    |--------------------------------------------------------------------------
    |
    | Define your config-driven feature flags here. When used alongside
    | "database_flags", these will always resolve from the config driver
    | (read-only). Otherwise, the global "driver" setting applies.
    |
    | Example:
    |     'new-checkout' => env('TOGGLE_NEW_CHECKOUT', false),
    |
    */

    'flags' => [
        'ai-assistant' => env('TOGGLE_AI_ASSISTANT', false),
        'mcp' => env('TOGGLE_MCP', false),
        'prerender-playlist-items' => env('TOGGLE_PRERENDER_PLAYLIST_ITEMS', false),
        'puppeteer-pipe' => env('TOGGLE_PUPPETEER_PIPE', false),
        'trmnl-liquid-laravel' => env('TOGGLE_TRMNL_LIQUID_LARAVEL', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Lab Experiments
    |--------------------------------------------------------------------------
    |
    | Display metadata for experimental feature toggles shown on the Lab page.
    | Flag values must remain booleans in "flags" above for the toggle package.
    |
    */

    'experiments' => [
        'ai-assistant' => [
            'title' => 'AI Assistant',
            'description' => 'Chat with an assistant that can list, create, update and render your recipes. Requires an AI provider API key (OpenRouter by default).',
        ],
        'mcp' => [
            'title' => 'MCP Server',
            'description' => 'Expose a Model Context Protocol server so AI tools can list, create, update, and render your recipes. Requires an MCP API token.',
        ],
        'prerender-playlist-items' => [
            'title' => 'Pre-render playlist items',
            'description' => 'Refresh the cache of the next playlist item before a device is expected to fetch it, so the image is ready when the device calls.',
        ],
        'puppeteer-pipe' => [
            'title' => 'Chromium over a pipe',
            'description' => 'Start Chromium for local renders over a pipe instead of a WebSocket, so it exits when a render times out instead of running on and holding its memory.',
        ],
        'trmnl-liquid-laravel' => [
            'title' => 'Next Generation TRMNL Liquid renderer',
            'description' => 'Render Liquid recipes with the trmnl-liquid-laravel package, which follows TRMNL\'s Liquid syntax and filters more closely. Turn this off to go back to the previous renderer.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Database-driven Flags
    |--------------------------------------------------------------------------
    |
    | List flag names that should be resolved from the database. These flags
    | are mutable at runtime via Toggle::enable() and Toggle::disable().
    | If a flag is not found in the database, it will fall back to config.
    |
    | Flags listed here will always use the database driver regardless of the
    | global driver setting.
    |
    | Example:
    |     'maintenance-banner',
    |     'beta-access',
    |
    */

    'database_flags' => [
        //
    ],

];
