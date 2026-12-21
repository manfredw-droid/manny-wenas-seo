<?php
/**
 * 1.4.1 review: a build that was already running when something changed must never be served from the cache.
 * php tests/llms-cache-generation.php [source-root]
 * serve() ends with exit, so each scenario runs in its own PHP process. Production MWSEO_Llms_Txt; WordPress helpers in memory.
 */
if ( isset( $argv[2] ) && 'child' === $argv[2] ) {
	define( 'ABSPATH', __DIR__ . '/' );
	$GLOBALS['db'] = array( 'blog_public' => 1, 'mwseo_options' => array( 'llms_enabled' => 1, 'post_types' => array() ) );
	$GLOBALS['tr'] = array();
	$seed          = json_decode( getenv( 'SEED' ), true );
	$GLOBALS['db']['mwseo_llms_gen'] = $seed['gen'];
	if ( isset( $seed['cache'] ) ) { $GLOBALS['tr']['mwseo_llms_cache'] = $seed['cache']; }
	function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['db'] ) ? $GLOBALS['db'][ $k ] : $d; }
	function update_option( $k, $v, $a = null ) { $GLOBALS['db'][ $k ] = $v; return true; }
	function get_transient( $k ) { return array_key_exists( $k, $GLOBALS['tr'] ) ? $GLOBALS['tr'][ $k ] : false; }
	function set_transient( $k, $v, $t ) { $GLOBALS['tr'][ $k ] = $v; return true; }
	function delete_transient( $k ) { unset( $GLOBALS['tr'][ $k ] ); return true; }
	function get_query_var( $k ) { return 1; }
	function nocache_headers() {}
	function status_header() {}
	function get_bloginfo( $k ) { return 'Disposable'; }
	function wp_strip_all_tags( $s ) { return $s; }
	function get_posts() { return array(); }
	function has_filter() { return false; }
	function add_filter() {}
	function remove_filter() {}
	function apply_filters( $h, $v ) { return $v; }
	function wp_parse_args( $a, $d = array() ) { return array_merge( $d, (array) $a ); }
	function __( $t, $d = '' ) { return $t; }
	register_shutdown_function( function () { echo "\n[gen-after:" . ( $GLOBALS['tr']['mwseo_llms_cache']['gen'] ?? 'none' ) . ']'; } );
	require $argv[1] . '/includes/class-mwseo-options.php';
	require $argv[1] . '/includes/class-mwseo-meta.php';
	require $argv[1] . '/includes/class-mwseo-llms-txt.php';
	MWSEO_Llms_Txt::serve();
	exit;
}
$root = $argv[1] ?? dirname( __DIR__ );
$pass = 0; $fail = 0;
function check( $ok, $label ) { global $pass, $fail; if ( $ok ) { ++$pass; } else { ++$fail; echo "FAIL $label\n"; } }
function run( $root, $seed ) {
	$p = proc_open( array( PHP_BINARY, __FILE__, $root, 'child' ), array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes, null, array( 'SEED' => json_encode( $seed ) ) );
	$out = stream_get_contents( $pipes[1] );
	proc_close( $p );
	return $out;
}
$out = run( $root, array( 'gen' => 'g2', 'cache' => array( 'gen' => 'g2', 'body' => "# CACHED\n" ) ) );
check( false !== strpos( $out, '# CACHED' ), 'a cache of the current generation is served' );
$out = run( $root, array( 'gen' => 'g2', 'cache' => array( 'gen' => 'g1', 'body' => "# STALE private post listed\n" ) ) );
check( false === strpos( $out, 'STALE' ) && false !== strpos( $out, '# Disposable' ), 'a build written after a flush (older generation) is not served; the body is rebuilt' );
check( false !== strpos( $out, '[gen-after:g2]' ), 'the rebuilt body is cached under the current generation' );
$out = run( $root, array( 'gen' => 'g2', 'cache' => "# OLD FORMAT\n" ) );
check( false === strpos( $out, 'OLD FORMAT' ), 'a cache in the old format (plain string) is not served' );
$out = run( $root, array( 'gen' => 'g2' ) );
check( false !== strpos( $out, '# Disposable' ) && false !== strpos( $out, '[gen-after:g2]' ), 'without a cache the body is built and stored' );
echo "$pass passed; $fail failed. Isolated PHP, one process per request; not WordPress runtime verification.\n";
exit( $fail ? 1 : 0 );
