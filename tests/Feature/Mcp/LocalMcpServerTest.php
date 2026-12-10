<?php

use App\Mcp\Servers\LocalMcpServer;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Server\Transport\FakeTransporter;

test('local mcp server authenticates as the first user', function (): void {
    app()['env'] = 'local';
    $firstUser = User::factory()->create();
    User::factory()->create();

    (new LocalMcpServer(new FakeTransporter))->start();

    expect(Auth::user()?->is($firstUser))->toBeTrue();
});

test('local mcp server stays unauthenticated without users', function (): void {
    app()['env'] = 'local';

    (new LocalMcpServer(new FakeTransporter))->start();

    expect(Auth::check())->toBeFalse();
});

test('local mcp server refuses to start outside the local environment', function (): void {
    User::factory()->create();

    expect(fn () => (new LocalMcpServer(new FakeTransporter))->start())
        ->toThrow(RuntimeException::class, 'The local MCP server can only be used in the local environment.');

    expect(Auth::check())->toBeFalse();
});
