<?php
/**
 * 1.4.1 isolated regressions: optional output is off by default, and a site that was already set up keeps it.
 * php tests/defaults-migration.php [source-root]
 * Production MWSEO_Options with an in-memory options table; no WordPress runtime.
 */
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['db'] = array();
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['db'] ) ? $GLOBALS['db'][ $k ] : $d; }
function update_option( $k, $v, $autoload = null ) { $GLOBALS['db'][ $k ] = $v; return true; }
function add_option( $k, $v, $dep = '', $autoload = null ) { if ( array_key_exists( $k, $GLOBALS['db'] ) ) { return false; } $GLOBALS['db'][ $k ] = $v; return true; }
function get_bloginfo( $s ) { return 'Disposable'; }
function wp_parse_args( $args, $defaults = array() ) { return array_merge( $defaults, $args ); }
$root = $argv[1] ?? dirname( __DIR__ );
require $root . '/includes/class-mwseo-options.php';

$pass = 0; $fail = 0;
function check( $ok, $label ) { global $pass, $fail; if ( $ok ) { ++$pass; } else { ++$fail; echo "FAIL $label\n"; } }
function reset_site( $db = array() ) { $GLOBALS['db'] = $db; MWSEO_Options::flush(); }

$optional = MWSEO_Options::OPTIONAL_OUTPUT;
$d        = MWSEO_Options::defaults();
check( 8 === count( $optional ), 'eight optional output switches' );
check( 1 === $d['robots_add_sitemap'] && ! in_array( 'robots_add_sitemap', $optional, true ), 'the robots.txt sitemap line stays on: it announces the standard sitemap' );
foreach ( $optional as $k ) { check( 0 === $d[ $k ], "default off: $k" ); }
check( 0 === $d['trends_enabled'] && 0 === $d['indexnow_enabled'], 'external services stay off' );

// New install: the activation writes the defaults, then the migration runs.
reset_site();
add_option( MWSEO_Options::KEY, MWSEO_Options::defaults() );
MWSEO_Options::migrate_defaults();
foreach ( $optional as $k ) { check( 0 === MWSEO_Options::get( $k ), "new install: $k off" ); }
check( 2 === get_option( 'mwseo_defaults_rev' ), 'new install: revision recorded' );

// Existing site that never saved a value for the output: it keeps running with it on.
reset_site( array( MWSEO_Options::KEY => array( 'title_separator' => '|' ) ) );
check( 0 === MWSEO_Options::get( 'sitemap_tags' ), 'before the migration the new default applies' );
MWSEO_Options::migrate_defaults();
foreach ( $optional as $k ) { check( 1 === MWSEO_Options::get( $k ), "existing site: $k keeps on" ); }
check( '|' === MWSEO_Options::get( 'title_separator' ), 'existing site: other settings untouched' );

// Existing site without any stored options row (plugin active, settings never saved).
reset_site();
MWSEO_Options::migrate_defaults();
check( 1 === MWSEO_Options::get( 'llms_enabled' ) && 1 === MWSEO_Options::get( 'sitemap_news' ), 'no options row: keeps on' );

// A choice the owner already made is never overwritten, on or off.
reset_site( array( MWSEO_Options::KEY => array( 'sitemap_tags' => 0, 'sitemap_news' => 1 ) ) );
MWSEO_Options::migrate_defaults();
check( 0 === MWSEO_Options::get( 'sitemap_tags' ), 'saved off stays off' );
check( 1 === MWSEO_Options::get( 'sitemap_news' ), 'saved on stays on' );
check( 1 === MWSEO_Options::get( 'sitemap_authors' ), 'unsaved switch of that site keeps on' );

// Runs once: a switch the owner turns off afterwards is not switched back on.
$opts = get_option( MWSEO_Options::KEY );
$opts['llms_enabled'] = 0;
update_option( MWSEO_Options::KEY, $opts );
MWSEO_Options::flush();
MWSEO_Options::migrate_defaults();
check( 0 === MWSEO_Options::get( 'llms_enabled' ), 'second run changes nothing' );

echo "$pass passed; $fail failed. Isolated PHP; not WordPress runtime verification.\n";
exit( $fail ? 1 : 0 );
