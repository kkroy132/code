# Tests

Two groups, no dependencies beyond PHP itself.

```
php tests/run.php              # unit only, needs nothing
php tests/run.php integration  # needs WordPress, a database and the fixture server
php tests/run.php all
```

## Unit

`tests/unit/` runs the plugin against `tests/bootstrap.php`, a small stand-in for
the parts of WordPress the plugin touches (`$wpdb`, the hook system, escaping,
the HTTP API, `WP_List_Table`). The `$wpdb` double records every statement, so a
suite can assert on the SQL that would have been sent, and it throws if an
unprepared placeholder ever reaches it.

These never touch a network or a database, so they are safe to run anywhere:

| Suite | Covers |
|---|---|
| `foundation` | bootstrap, autoloading, schema, admin menu |
| `scanner` | URL normalisation, link extraction, storage rules, batch chaining |
| `checker` | priority tiers, HEAD/GET fallback, failure thresholds, host spacing |
| `list-table` | columns, filters, sorting and search whitelists, escaping |
| `storage-and-packaging` | pruning, request caches, table-name collision guard, readme and package layout |
| `auto-scan` | rescan on save, recovery of settled links |
| `url-guard` | SSRF: schemes, ports, credentials, private and reserved ranges in IPv4 and IPv6, obfuscated addresses, redirect policy |

## Integration

`tests/integration/` runs against a real WordPress install, a real database and
a real HTTP server, which is where schema migrations, Action Scheduler and the
HTTP stack can actually be observed.

Start the fixture server first:

```
php -S 127.0.0.1:8899 tests/server/router.php
```

It answers `/ok`, `/missing`, `/moved`, `/head-blocked`, `/forbidden`, `/slow`
and `/to-private` with the responses a link checker has to tell apart, and logs
every request so a suite can assert that a blocked address was never contacted.

Point the suites at your install if the defaults do not match:

| Variable | Default |
|---|---|
| `LWBLC_WP_ROOT` | `/tmp/wpcore` |
| `LWBLC_TEST_SERVER` | `http://127.0.0.1:8899` |
| `LWBLC_TEST_LOG` | `<temp dir>/lwblc-access.log` |

The plugin must be active in that install, and the database is written to
freely — point this at a throwaway site, never a real one.

| Suite | Covers |
|---|---|
| `scan-and-check` | a full scan and check cycle end to end |
| `auto-scan-and-recovery` | rescan on save, monthly recovery, index use under `EXPLAIN` |
| `migration` | upgrade from a real 1.1.1 schema, duplicates, interruption, locking, fresh install |
| `hardening` | SSRF over the real HTTP stack, redirect handling, keyset paging, cancellation |
| `uninstall` | table, options, queued actions and user meta removed |

## Notes

The suites use the reserved `example.com` and `example.test` domains, which do
not resolve. `tests/bootstrap.php` marks them trusted so link checking under
test does not depend on live DNS; `url-guard` clears that list before it runs so
it sees the guard's real verdicts.

`tests/` is listed in `.distignore` and is not part of the distributed plugin.
