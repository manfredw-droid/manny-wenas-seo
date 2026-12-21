<?php
/**
 * 1.4.1: the weekly / activation / settings-save rebuild of llms.txt does nothing while llms.txt is off.
 * php tests/llms-regenerate-gated.php [source-root]
 * Production MWSEO_Llms_Txt and MWSEO_Options; WordPress helpers in memory. Not WordPress runtime verification.
 */
define( 'ABSPATH', __DIR__ . '/' );
$root = $argv[1] ?? dirname( __DIR__ );
$GLOBALS['db']    = array( 'blog_public' => 1, 'mwseo_options' => array( 'llms_enabled' => 0, 'post_types' => array() ) );
$GLOBALS['tr']    = array();
$GLOBALS['posts'] = 0;
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['db'] ) ? $GLOBALS['db'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['db'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['db'][ $k ] ); return true; }
function delete_transient( $k ) { unset( $GLOBALS['tr'][ $k ] ); return true; }
function get_bloginfo( $k ) { return 'Disposable'; }
function wp_strip_all_tags( $s ) { return $s; }
function get_posts() { ++$GLOBALS['posts']; return array(); }
function has_filter() { return false; }
function add_filter() {}
function remove_filter() {}
function apply_filters( $h, $v ) { return $v; }
function wp_parse_args( $a, $d = array() ) { return array_merge( $d, (array) $a ); }
function __( $t, $d = '' ) { return $t; }
require $root . '/includes/class-mwseo-options.php';
require $root . '/includes/class-mwseo-meta.php';
require $root . '/includes/class-mwseo-llms-txt.php';
$pass = 0; $fail = 0;
function check( $ok, $label ) { global $pass, $fail; if ( $ok ) { ++$pass; } else { ++$fail; echo "FAIL $label\n"; } }

$GLOBALS['db']['mwseo_llms_txt'] = 'old snapshot from when it was on';
MWSEO_Llms_Txt::regenerate();
check( 0 === $GLOBALS['posts'], 'off: nothing is queried or built' );
check( ! array_key_exists( 'mwseo_llms_txt', $GLOBALS['db'] ), 'off: a snapshot from an earlier time it was on is removed' );
check( array_key_exists( 'mwseo_llms_gen', $GLOBALS['db'] ), 'off: the cache generation is still renewed (a later switch-on never serves old output)' );

MWSEO_Llms_Txt::regenerate();
check( 0 === $GLOBALS['posts'] && ! array_key_exists( 'mwseo_llms_txt', $GLOBALS['db'] ), 'off: running it again changes nothing' );

$GLOBALS['db']['mwseo_options']['llms_enabled'] = 1;
MWSEO_Options::flush();
MWSEO_Llms_Txt::regenerate();
check( isset( $GLOBALS['db']['mwseo_llms_txt'] ) && 0 === strpos( $GLOBALS['db']['mwseo_llms_txt'], '# Disposable' ), 'on: the snapshot is built and stored' );
echo "$pass passed; $fail failed. Isolated PHP; not WordPress runtime verification.\n";
exit( $fail ? 1 : 0 );
