# CI

`.github/workflows/ci.yml` runs on every pull request and push to `main`:

- **Standalone tests** on PHP 8.2 and 8.5: syntax check, the PHP tests that need no WordPress, and the `.cjs` tests.
- **WordPress tests** on the latest WordPress with PHP 8.2 (MySQL 8.0 and MariaDB 10.11) and PHP 8.5, via `tests/ci/run-wordpress.sh`.
- **Plugin Check** on the plugin as shipped (`.distignore`): the WordPress.org categories (general, plugin_repo, security) in strict mode, so warnings fail too. The performance category is not run: it applies WordPress VIP hosting rules and flags two deliberate choices (`suppress_filters` in the Overview's cache-warming query, `post__not_in` in llms.txt). The zip is kept as a build artifact for 14 days.

Every Monday, and on demand (Actions → CI → Run workflow), the WordPress tests also run on WordPress 6.4 (oldest supported, also on MariaDB), 6.9, PHP 8.3/8.4 and the WordPress nightly. A nightly failure is reported but does not fail the run.

## Running the WordPress tests locally

Only against a throwaway database:

```sh
MWSEO_DB_NAME=wordpress_test MWSEO_DB_HOST=127.0.0.1 tests/ci/run-wordpress.sh /path/to/fresh/wordpress
```

The script copies `tests/ci/wp-config.php` into that WordPress, installs one site per table prefix the tests ask for, activates the plugin and runs the tests. A test only passes when it exits 0, prints at least one passed check and reports no failure, and the debug log must have no entries from the plugin's files.

Not in CI yet (they need a multisite, a must-use fixture or their own database): `interface`, `rewrite-recovery`, `media-index-*`, `media-sitemaps`, `sitemap-pagination`, `canonical-urls`, `importer-statuses-booleans`, `llms-noindex-cornerstone`, `uninstall-preservation-wordpress`.
