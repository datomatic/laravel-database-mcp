<?php

declare(strict_types=1);

use Datomatic\LaravelDatabaseMcp\LaravelDatabaseMcpServiceProvider;

it('forwards the deprecated oauth options to mcp-support', function (): void {
    config()->set('database-mcp.dedupe_oauth_clients', false);
    config()->set('database-mcp.oauth_token_ttl', 15);
    config()->set('database-mcp.oauth_refresh_token_ttl', 43200);

    (new LaravelDatabaseMcpServiceProvider(app()))->register();

    expect(config('mcp-support.dedupe_oauth_clients'))->toBeFalse()
        ->and(config('mcp-support.oauth_token_ttl'))->toBe(15)
        ->and(config('mcp-support.oauth_refresh_token_ttl'))->toBe(43200);
});

it('lets the mcp-support options win over the deprecated ones', function (): void {
    config()->set('database-mcp.oauth_token_ttl', 15);
    config()->set('mcp-support.oauth_token_ttl', 5);

    (new LaravelDatabaseMcpServiceProvider(app()))->register();

    expect(config('mcp-support.oauth_token_ttl'))->toBe(5);
});

it('keeps the mcp-support defaults when the deprecated options are not set', function (): void {
    (new LaravelDatabaseMcpServiceProvider(app()))->register();

    expect(config('mcp-support.dedupe_oauth_clients'))->toBeTrue()
        ->and(config('mcp-support.oauth_token_ttl'))->toBeNull();
});
