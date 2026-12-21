<?php

declare(strict_types=1);

use Datomatic\LaravelDatabaseMcp\Servers\DatabaseServer;
use Datomatic\LaravelDatabaseMcp\Tools\DescribeDatabaseTool;
use Datomatic\LaravelDatabaseMcp\Tools\QueryDatabaseTool;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

function userWithTables(array $tables): GenericUser
{
    return new GenericUser(['id' => 1, 'tables' => $tables]);
}

function describedTables(GenericUser $user): array
{
    $content = (fn (): array => $this->response->toArray())->call(
        DatabaseServer::actingAs($user)->tool(DescribeDatabaseTool::class),
    );

    return array_column(json_decode($content['result']['content'][0]['text'], true)['tables'], 'table');
}

beforeEach(function (): void {
    config(['database-mcp.table_gate' => 'query-database-table']);

    Gate::define('query-database-table', static fn (GenericUser $user, string $table): bool => in_array($table, $user->tables, true));
});

it('describes only the tables the user may see', function (): void {
    expect(describedTables(userWithTables(['users', 'orders'])))->toBe(['orders', 'users']);
});

it('shows different tables to different users', function (): void {
    expect(describedTables(userWithTables(['users'])))->toBe(['users'])
        ->and(describedTables(userWithTables(['countries'])))->toBe(['countries']);
});

it('refuses to describe or query a table the user may not see', function (string $tool): void {
    DatabaseServer::actingAs(userWithTables(['users']))
        ->tool($tool, ['table' => 'orders'])
        ->assertHasErrors(["Table 'orders' is not available."]);
})->with([DescribeDatabaseTool::class, QueryDatabaseTool::class]);

it('queries a table the user may see', function (): void {
    DB::table('users')->insert(['email' => 'visible@example.com', 'password' => 'x']);

    DatabaseServer::actingAs(userWithTables(['users']))
        ->tool(QueryDatabaseTool::class, ['table' => 'users', 'columns' => ['email']])
        ->assertOk()
        ->assertSee('visible@example.com');
});

it('refuses a join with a table the user may not see', function (): void {
    DatabaseServer::actingAs(userWithTables(['orders']))
        ->tool(QueryDatabaseTool::class, [
            'table' => 'orders',
            'joins' => [['table' => 'users', 'on' => 'user_id']],
        ])
        ->assertHasErrors(["Cannot join table 'users'."]);
});

it('joins a table the user may see', function (): void {
    $userId = DB::table('users')->insertGetId(['email' => 'buyer@example.com', 'password' => 'x']);
    DB::table('orders')->insert(['code' => 'ORDER-1', 'user_id' => $userId]);

    DatabaseServer::actingAs(userWithTables(['orders', 'users']))
        ->tool(QueryDatabaseTool::class, [
            'table' => 'orders',
            'columns' => ['code'],
            'joins' => [['table' => 'users', 'on' => 'user_id', 'columns' => ['email']]],
        ])
        ->assertOk()
        ->assertSee('buyer@example.com');
});

it('hides relationships to tables the user may not see', function (): void {
    $content = (fn (): array => $this->response->toArray())->call(
        DatabaseServer::actingAs(userWithTables(['orders']))->tool(DescribeDatabaseTool::class),
    );

    expect($content['result']['content'][0]['text'])->not->toContain('users.');
});

it('cannot widen the lists', function (): void {
    Gate::define('query-database-table', static fn (GenericUser $user, string $table): bool => true);

    $tables = describedTables(userWithTables([]));

    expect($tables)->not->toContain('password_resets', 'telescope_entries')
        ->and($tables)->toContain('users');
});

it('shows no table to a user that is not authenticated', function (): void {
    DatabaseServer::tool(QueryDatabaseTool::class, ['table' => 'users'])
        ->assertHasErrors(["Table 'users' is not available."]);
});

it('checks no per-table ability when the gate is not set', function (): void {
    config(['database-mcp.table_gate' => null]);

    DatabaseServer::tool(QueryDatabaseTool::class, ['table' => 'users'])->assertOk();
});
