<?php
/**
 * 1.4.1 review regressions that need a real database: the SQL itself is run, not read.
 *   MWSEO_TEST_MYSQL_SOCKET=/path/to/mysql.sock php tests/real-mysql-sql.php [source-root]
 * Optional: MWSEO_TEST_MYSQL_HOST / _PORT / _USER / _PASS instead of the socket. Without a database the
 * test says so and exits 0; CI that has no database must not count that as a pass for these rules.
 * Production code under test: MWSEO_Meta::indexable_where_sql(), MWSEO_Overview::check_sql() and
 * MWSEO_Overview::set_sql(). Only $wpdb is replaced, by a thin wrapper around mysqli.
 */
define( 'ABSPATH', __DIR__ . '/' );
function __( $t, $d = '' ) { return $t; }
function esc_sql( $s ) { return $s; }

$sock = getenv( 'MWSEO_TEST_MYSQL_SOCKET' );
$host = getenv( 'MWSEO_TEST_MYSQL_HOST' );
if ( ! $sock && ! $host ) {
	echo "SKIPPED: no MWSEO_TEST_MYSQL_SOCKET or MWSEO_TEST_MYSQL_HOST; the SQL was not run.\n";
	exit( getenv( 'MWSEO_REQUIRE_DB' ) ? 1 : 0 );
}
mysqli_report( MYSQLI_REPORT_OFF );
$db = new mysqli( $host ? $host : 'localhost', getenv( 'MWSEO_TEST_MYSQL_USER' ) ?: 'root', getenv( 'MWSEO_TEST_MYSQL_PASS' ) ?: '', '', (int) ( getenv( 'MWSEO_TEST_MYSQL_PORT' ) ?: 3306 ), $sock ?: null );
if ( $db->connect_errno ) {
	echo 'FAIL cannot connect: ' . $db->connect_error . "\n";
	exit( 1 );
}
$db->query( 'DROP DATABASE IF EXISTS mwseo_sqltest' );
$db->query( 'CREATE DATABASE mwseo_sqltest CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci' );
$db->select_db( 'mwseo_sqltest' );
$db->query( 'CREATE TABLE wp_posts ( ID bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY )' );
$db->query( 'CREATE TABLE wp_postmeta ( meta_id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, post_id bigint unsigned NOT NULL DEFAULT 0, meta_key varchar(255) DEFAULT NULL, meta_value longtext, KEY post_id (post_id), KEY meta_key (meta_key(191)) )' );

$GLOBALS['wpdb'] = new class( $db ) {
	public $postmeta = 'wp_postmeta';
	public $posts    = 'wp_posts';
	private $db;
	public function __construct( $db ) { $this->db = $db; }
	public function prepare( $sql, $args ) {
		$args = is_array( $args ) ? $args : array_slice( func_get_args(), 1 );
		$i    = 0;
		// Like WordPress: %s placeholders are quoted and escaped; %% stays one literal percent sign.
		$out = preg_replace_callback( '/%(%|s|d)/', function ( $m ) use ( &$i, $args ) {
			if ( '%' === $m[1] ) { return '%'; }
			$v = $args[ $i++ ];
			return 'd' === $m[1] ? (string) (int) $v : "'" . $this->db->real_escape_string( (string) $v ) . "'";
		}, $sql );
		return $out;
	}
};
class MWSEO_Compat {
	public static $owns = false;
	public static function owns_title_fields() { return self::$owns; }
	public static function rank_math_active() { return false; }
}
$root = $argv[1] ?? dirname( __DIR__ );
require $root . '/includes/class-mwseo-meta.php';
require $root . '/includes/class-mwseo-overview.php';

$pass = 0; $fail = 0;
function check( $ok, $label ) { global $pass, $fail; if ( $ok ) { ++$pass; } else { ++$fail; echo "FAIL $label\n"; } }
function post( $rows ) {
	global $db;
	$db->query( 'INSERT INTO wp_posts VALUES ()' );
	$id = $db->insert_id;
	foreach ( $rows as $k => $list ) {
		foreach ( is_array( $list ) ? $list : array( $list ) as $v ) {
			$db->query( sprintf( "INSERT INTO wp_postmeta (post_id, meta_key, meta_value) VALUES (%d, '%s', %s)", $id, $db->real_escape_string( $k ), null === $v ? 'NULL' : "'" . $db->real_escape_string( $v ) . "'" ) );
		}
	}
	return $id;
}
function ids( $where ) {
	global $db;
	$r = $db->query( "SELECT ID FROM wp_posts WHERE $where ORDER BY ID" );
	if ( ! $r ) { echo 'SQL ERROR: ' . $db->error . "\n"; return null; }
	return array_map( 'intval', array_column( $r->fetch_all( MYSQLI_ASSOC ), 'ID' ) );
}

// ---- noindex: the SQL must agree with MWSEO_Meta::get( $id, 'noindex' ) ----
$n = '_mwseo_noindex';
$cases = array(
	'none'        => array( array(), true ),
	'1'           => array( array( $n => '1' ), false ),
	'true'        => array( array( $n => 'true' ), false ),
	'on'          => array( array( $n => 'on' ), false ),
	'0'           => array( array( $n => '0' ), true ),
	'empty'       => array( array( $n => '' ), true ),
	'null'        => array( array( $n => null ), true ),
	'TRUE (case)' => array( array( $n => 'TRUE' ), true ),
	'first 1, then 0'  => array( array( $n => array( '1', '0' ) ), false ),
	'first 0, then 1'  => array( array( $n => array( '0', '1' ) ), true ),
	'first on, then empty' => array( array( $n => array( 'on', '' ) ), false ),
	'first empty, then true' => array( array( $n => array( '', 'true' ) ), true ),
);
$expect = array();
foreach ( $cases as $label => $c ) {
	$id = post( $c[0] );
	if ( $c[1] ) { $expect[] = $id; }
	$ids_by_label[ $label ] = $id;
}
// get() in PHP, applied to the same rows: the first row decides, '1', 'true' and 'on' are noindex.
foreach ( $cases as $label => $c ) {
	$first   = isset( $c[0][ $n ] ) ? (array) $c[0][ $n ] : array();
	$first   = $first ? (string) $first[0] : '';
	$php     = ! in_array( $first, MWSEO_Meta::BOOLEAN_TRUE, true );
	check( $php === $c[1], "fixture agrees with MWSEO_Meta::get() rule: $label" );
}
$got = ids( MWSEO_Meta::indexable_where_sql( 'wp_posts.ID' ) );
check( $got === $expect, 'indexable_where_sql lists exactly the posts get() treats as indexable' );
foreach ( array( 'true', 'on', '1' ) as $v ) {
	check( ! in_array( $ids_by_label[ $v ], (array) $got, true ), "a post stored as '$v' is not listed" );
}
check( ! in_array( $ids_by_label['first 1, then 0'], (array) $got, true ), 'duplicate rows: the first row decides (1 then 0 is noindex)' );
check( in_array( $ids_by_label['first 0, then 1'], (array) $got, true ), 'duplicate rows: the first row decides (0 then 1 is indexable)' );
// The prefilter that stays in the queries must never drop a post the exact rule keeps.
$pre = ids( "( NOT EXISTS ( SELECT 1 FROM wp_postmeta p WHERE p.post_id = wp_posts.ID AND p.meta_key = '_mwseo_noindex' ) OR EXISTS ( SELECT 1 FROM wp_postmeta p WHERE p.post_id = wp_posts.ID AND p.meta_key = '_mwseo_noindex' AND p.meta_value != '1' ) )" );
check( array() !== array_diff( (array) $got, (array) $pre ), 'documented: the old prefilter (value != 1) lost a post whose row has a NULL value' );
$cnt = $db->query( "SELECT COUNT(*) c FROM wp_postmeta WHERE meta_key = '_mwseo_noindex' AND meta_value IS NULL" )->fetch_assoc();
check( 1 === (int) $cnt['c'], 'fixture: the NULL row really exists' );
$pre = ids( "( NOT EXISTS ( SELECT 1 FROM wp_postmeta p WHERE p.post_id = wp_posts.ID AND p.meta_key = '_mwseo_noindex' ) OR EXISTS ( SELECT 1 FROM wp_postmeta p WHERE p.post_id = wp_posts.ID AND p.meta_key = '_mwseo_noindex' ) )" );
check( array() === array_diff( (array) $got, (array) $pre ), 'the meta_query prefilter (no row, or any row) is a superset of the exact rule, NULL values included' );
check( in_array( $ids_by_label['null'], (array) $got, true ), 'a NULL value row is indexable, as get() reads it' );

// ---- Overview: native title variables are not leftovers ----
$db->query( 'TRUNCATE wp_posts' );
$db->query( 'TRUNCATE wp_postmeta' );
$t = '_mwseo_title';
$d = '_mwseo_desc';
$p_native   = post( array( $t => '%%title%% %%sep%% %%sitename%%' ) );
$p_all4     = post( array( $t => '%%tagline%% | %%title%% %%sep%% %%sitename%%' ) );
$p_unknown  = post( array( $t => '%%title%% %%author%%' ) );
$p_yoast    = post( array( $t => '%title% %sep% %sitename%' ) );
$p_plain    = post( array( $t => 'A plain title that is long enough' ) );
$p_percent  = post( array( $t => '50% off, 100% sure' ) );
$p_desc_var = post( array( $d => 'Read %%title%% now' ) );
$p_desc_ok  = post( array( $d => 'Read this now' ) );
$p_mixed    = post( array( $t => '%%title%% %%sitename%%', $d => 'About %%sitename%%' ) );
$got = ids( MWSEO_Overview::check_sql( 'variables', 'wp_posts.ID' ) );
check( ! in_array( $p_native, (array) $got, true ), 'Overview: %%title%% %%sep%% %%sitename%% is a valid native title' );
check( ! in_array( $p_all4, (array) $got, true ), 'Overview: all four native variables are valid in a title' );
check( in_array( $p_unknown, (array) $got, true ), 'Overview: an unknown variable in a title is still flagged' );
check( in_array( $p_yoast, (array) $got, true ), 'Overview: Yoast-style %title% is still flagged' );
check( ! in_array( $p_plain, (array) $got, true ) && ! in_array( $p_percent, (array) $got, true ), 'Overview: plain text and a stray percent sign are not flagged' );
check( in_array( $p_desc_var, (array) $got, true ), 'Overview: a variable in a description is a leftover (descriptions are not templates)' );
check( ! in_array( $p_desc_ok, (array) $got, true ), 'Overview: a clean description is not flagged' );
check( in_array( $p_mixed, (array) $got, true ), 'Overview: a valid title does not hide a leftover in the description' );
foreach ( array( 'title_length', 'desc_length', 'title_short', 'desc_short' ) as $c ) {
	check( null !== ids( MWSEO_Overview::check_sql( $c, 'wp_posts.ID' ) ), "Overview: $c runs on MySQL" );
}

// ---- keyphrase_only uses the keyphrase the scorer uses (set_sql) ----
$db->query( 'TRUNCATE wp_posts' );
$db->query( 'TRUNCATE wp_postmeta' );
$f = '_mwseo_focus';
$y = '_yoast_wpseo_focuskw';
$r = 'rank_math_focus_keyword';
$k_own    = post( array( $f => 'own phrase' ) );
$k_yoast  = post( array( $y => 'yoast phrase' ) );
$k_rank   = post( array( $r => 'rank phrase, second' ) );
$k_clear  = post( array( $f => '', $y => 'old yoast phrase' ) );
$k_none   = post( array() );
$k_blank  = post( array( $f => '' ) );
$got = ids( MWSEO_Overview::set_sql( 'focus', 'wp_posts.ID' ) );
check( array( $k_own, $k_yoast, $k_rank ) === $got, 'keyphrase: own, imported Yoast and imported Rank Math count; an explicit empty value and nothing do not' );
check( ! in_array( $k_clear, (array) $got, true ), 'keyphrase: an explicitly cleared keyphrase stays cleared although Yoast still has one' );

$db->query( 'DROP DATABASE mwseo_sqltest' );
echo "$pass passed; $fail failed. Run against a real MySQL server (" . $db->server_info . ").\n";
exit( $fail ? 1 : 0 );
