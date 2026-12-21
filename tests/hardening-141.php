<?php
/**
 * 1.4.1 isolated regressions: IndexNow follows the enabled post types, sitemap child URLs work on plain
 * permalinks, the OAuth state is random and works once.
 * php tests/hardening-141.php [source-root]
 * Production classes with a few WordPress helpers in memory; no WordPress runtime.
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
$GLOBALS['db'] = array();
$GLOBALS['tr'] = array();
$GLOBALS['user'] = 7;
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['db'] ) ? $GLOBALS['db'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['db'][ $k ] = $v; return true; }
function get_bloginfo( $s ) { return 'Disposable'; }
function wp_parse_args( $a, $d = array() ) { return array_merge( $d, $a ); }
function home_url( $path = '' ) { return 'https://disposable.example' . $path; }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
function get_current_user_id() { return $GLOBALS['user']; }
function set_transient( $k, $v, $t ) { $GLOBALS['tr'][ $k ] = $v; return true; }
function get_transient( $k ) { return array_key_exists( $k, $GLOBALS['tr'] ) ? $GLOBALS['tr'][ $k ] : false; }
function delete_transient( $k ) { unset( $GLOBALS['tr'][ $k ] ); return true; }
function wp_generate_password( $len = 12, $special = true ) { return substr( bin2hex( random_bytes( $len ) ), 0, $len ); }
$root = $argv[1] ?? dirname( __DIR__ );
require $root . '/includes/class-mwseo-options.php';
require $root . '/includes/class-mwseo-indexnow.php';
require $root . '/includes/class-mwseo-sitemaps.php';
require $root . '/includes/class-mwseo-gsc.php';

$pass = 0; $fail = 0;
function check( $ok, $label ) { global $pass, $fail; if ( $ok ) { ++$pass; } else { ++$fail; echo "FAIL $label\n"; } }

// IndexNow: the enabled post types, not a fixed pair.
$GLOBALS['db']['mwseo_options'] = array( 'post_types' => array( 'post', 'page', 'review' ) );
MWSEO_Options::flush();
check( MWSEO_Indexnow::is_ping_type( 'post' ) && MWSEO_Indexnow::is_ping_type( 'page' ), 'indexnow: post and page' );
check( MWSEO_Indexnow::is_ping_type( 'review' ), 'indexnow: an enabled custom post type is pinged' );
check( ! MWSEO_Indexnow::is_ping_type( 'product' ), 'indexnow: a type that is not enabled is not pinged' );
$GLOBALS['db']['mwseo_options'] = array( 'post_types' => array( 'post' ) );
MWSEO_Options::flush();
check( ! MWSEO_Indexnow::is_ping_type( 'page' ), 'indexnow: page is not pinged once SEO is not enabled for it' );

// Sitemap child URLs.
$GLOBALS['db']['permalink_structure'] = '/%postname%/';
check( 'https://disposable.example/mwseo-post-sitemap.xml' === MWSEO_Sitemaps::child_url( 'post', 1 ), 'pretty: first page' );
check( 'https://disposable.example/mwseo-post-sitemap3.xml' === MWSEO_Sitemaps::child_url( 'post', 3 ), 'pretty: later page' );
check( 'https://disposable.example/mwseo-news-sitemap.xml' === MWSEO_Sitemaps::child_url( 'news' ), 'pretty: page defaults to the first' );
$GLOBALS['db']['permalink_structure'] = '';
check( 'https://disposable.example/?mwseo_sitemap=post' === MWSEO_Sitemaps::child_url( 'post', 1 ), 'plain: first page uses the query-string form' );
check( 'https://disposable.example/?mwseo_sitemap=image&mwseo_page=2' === MWSEO_Sitemaps::child_url( 'image', 2 ), 'plain: later page carries the page number' );
check( false === strpos( MWSEO_Sitemaps::child_url( 'tag', 4 ), '.xml' ), 'plain: no file name that the site cannot route' );
check( MWSEO_Sitemaps::child_url( 'post', 0 ) === MWSEO_Sitemaps::child_url( 'post', 1 ), 'a page number below one is the first page' );

// OAuth state.
$s1 = MWSEO_Gsc::new_state();
$s2 = MWSEO_Gsc::new_state();
check( 32 === strlen( $s1 ) && $s1 !== $s2, 'oauth: 32 random characters, different each time' );
check( MWSEO_Gsc::consume_state( $s2 ), 'oauth: the issued state is accepted' );
check( ! MWSEO_Gsc::consume_state( $s2 ), 'oauth: the same state does not work twice' );
MWSEO_Gsc::new_state();
check( ! MWSEO_Gsc::consume_state( 'not-the-state' ), 'oauth: a wrong state is refused' );
check( ! MWSEO_Gsc::consume_state( '' ), 'oauth: an empty state is refused' );
$mine = MWSEO_Gsc::new_state();
$GLOBALS['user'] = 8;
check( ! MWSEO_Gsc::consume_state( $mine ), 'oauth: another user cannot use it' );
$GLOBALS['user'] = 7;
check( ! MWSEO_Gsc::consume_state( 'x' ) && ! MWSEO_Gsc::consume_state( $mine ), 'oauth: a failed attempt clears it' );

echo "$pass passed; $fail failed. Isolated PHP; not WordPress runtime verification.\n";
exit( $fail ? 1 : 0 );
