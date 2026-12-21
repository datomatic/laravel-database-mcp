# Changelog

All notable changes to this package are documented in this file.

## 1.5.0 - 2026-12-21

### Added

- Optional per-user table gate: set `table_gate` to an ability name and each user sees, queries
  and joins only the tables the gate allows. The gate can only narrow `allowed_tables` and
  `denied_tables`. It is `null` by default, so nothing changes until you set it.

## 1.4.0 - 2026-12-16

### Added

- Masking of single keys inside JSON columns: give a `keys` map in `masked_columns`. The other
  keys stay in clear. Older versions read this entry as `redact`, so a downgrade hides the whole
  column instead of exposing it.

## 1.3.0 - 2026-11-30

### Changed

- Gate and route registration, the audit log, OAuth client deduplication and MCP token lifetimes
  moved to the new [`datomatic/laravel-mcp-support`](https://github.com/datomatic/laravel-mcp-support)
  package, shared with [`datomatic/laravel-log-mcp`](https://github.com/datomatic/laravel-log-mcp).
  The OAuth bindings are now registered once, even with several MCP servers installed.

### Deprecated

- `database-mcp.dedupe_oauth_clients`, `database-mcp.oauth_token_ttl` and
  `database-mcp.oauth_refresh_token_ttl` (`DATABASE_MCP_DEDUPE_OAUTH_CLIENTS`,
  `DATABASE_MCP_OAUTH_TOKEN_TTL`, `DATABASE_MCP_OAUTH_REFRESH_TOKEN_TTL`): use
  `MCP_DEDUPE_OAUTH_CLIENTS`, `MCP_OAUTH_TOKEN_TTL` and `MCP_OAUTH_REFRESH_TOKEN_TTL`. The old
  values are still forwarded and will be removed in 2.0.

### Removed

- The internal `Bridge\*`, `Http\Controllers\DedupedOAuthRegisterController` and
  `Support\AuditLog` classes, now in `Datomatic\LaravelMcpSupport`.

## 1.1.0 - 2026-11-16

### Added

- Tenant scoping for single-database multi-tenant applications: set `tenant.column` and register a
  resolver with `DatabaseMcp::resolveTenantUsing()`. Queries on tables with the column are filtered
  on the current tenant (base table in `WHERE`, joined tables in the `ON` clause), the column is
  hidden, and tables without it are hidden unless listed in `tenant.shared_tables`. Queries are
  rejected when no tenant is resolved.

## 1.0.0 - 2026-11-15

### Security

- Fixed a deny-list bypass: a schema-qualified table name (e.g. `main.password_resets`, or
  `otherdb.table` on MySQL) passed the table checks and could be queried. Tables are now matched
  by their exact name against the listing of allowed tables.
- PostgreSQL and SQLite now only expose tables in the connection's own schema (`search_path` /
  `main`), as MySQL already did.

### Added

- Wildcard patterns in `denied_tables` and `denied_columns` (`telescope_*`, `*_token`).
- Table-scoped denied columns (`users.email`, `customers.*_iban`).
- `allowed_tables` allowlist mode.
- `include_views` option to expose database views.
- Filter operators: `not_like`, `starts_with`, `ends_with`, `in`, `not_in`, `between`, `is_null`,
  `is_not_null` (list operators take a new `values` key).
- Filters and `order_by` may target joined table columns (`table.column`).
- `sort` parameter for multi-column ordering.
- `query_timeout` option (default 10 seconds) on MySQL, MariaDB and PostgreSQL.
- `audit_log` option to log every tool call with user, arguments, outcome and duration.
- `masked_columns` option to anonymise sensitive columns instead of hiding them, with the
  `redact`, `partial`, `email` and `hash` (keyed pseudonym) strategies. Masked columns cannot be
  sorted, grouped, pattern-matched or aggregated except with `COUNT`; `searchable` ones accept `=`
  with the full exact value. `describe_database` flags them. New `mask_key` option for `hash`.

### Changed

- Default `denied_tables` now also cover `notifications`, `webhook_calls`, `telescope_*`,
  `pulse_*` and all `oauth_*` tables.
- Default `denied_columns` are now `password`, `two_factor_recovery_codes`, `*_token`, `*_secret`.
- Table names must match exactly (case included) the name in the database.
- `query_timeout` is on by default (10 seconds).
- Dropped Laravel 11 support (end of life); requires Laravel 12.41.1+ or 13 (same floor as `laravel/mcp` 1.x).
- Requires `laravel/mcp` ^1.0 (dropped 0.9).

See [UPGRADE.md](UPGRADE.md) for upgrade steps.

## Earlier releases

See the [GitHub releases](https://github.com/datomatic/laravel-database-mcp/releases) for
`v0.0.1` – `v0.2.0`.
