<?php

declare(strict_types=1);

namespace Datomatic\LaravelDatabaseMcp;

use Datomatic\LaravelDatabaseMcp\Servers\DatabaseServer;
use Datomatic\LaravelMcpSupport\McpEndpoint;
use Illuminate\Support\ServiceProvider;
use Override;

class LaravelDatabaseMcpServiceProvider extends ServiceProvider
{
    #[Override]
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/database-mcp.php', 'database-mcp');

        $this->forwardDeprecatedOAuthConfig();
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/database-mcp.php' => config_path('database-mcp.php'),
            ], 'database-mcp-config');
        }

        McpEndpoint::defineFallbackGate(config('database-mcp.gate'));

        if (config('database-mcp.register_route') !== true) {
            return;
        }

        McpEndpoint::register(
            (string) config('database-mcp.path', 'database-mcp'),
            DatabaseServer::class,
            (array) config('database-mcp.middleware', []),
            config('database-mcp.gate'),
        );
    }

    /**
     * The OAuth options moved to datomatic/laravel-mcp-support. Values still
     * set on the deprecated "database-mcp" keys are forwarded there, unless
     * the new "mcp-support" keys are set too.
     */
    private function forwardDeprecatedOAuthConfig(): void
    {
        if (config('database-mcp.dedupe_oauth_clients') === false) {
            config()->set('mcp-support.dedupe_oauth_clients', false);
        }

        foreach (['oauth_token_ttl', 'oauth_refresh_token_ttl'] as $key) {
            if (config("database-mcp.{$key}") === null) {
                continue;
            }

            if (config("mcp-support.{$key}") !== null) {
                continue;
            }

            config()->set("mcp-support.{$key}", config("database-mcp.{$key}"));
        }
    }
}
