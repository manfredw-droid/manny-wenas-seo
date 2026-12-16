<?php
/**
 * 1.2: SEO Overview date filter on publication date (post_date, in the site's time zone).
 * php tests/overview-date-filter-wordpress.php /disposable/site/wp-load.php
 *
 * Requires real WordPress with the Manny plugin activated on a DISPOSABLE site: a solstice_ table prefix,
 * or MWSEO_DISPOSABLE_SITE=1. Seeds posts directly in the database (title prefix "dfx-") with chosen
 * local and GMT dates, and removes them again, also after a failure.
 */
if ( 'cli' !== PHP_SAPI || empty( $argv[1] ) ) {
	exit( "This test runs from the command line on a disposable site only.\n" );
}
require $argv[1];
if ( 0 !== strpos( $wpdb->prefix, 'solstice_' ) && '1' !== getenv( 'MWSEO_DISPOSABLE_SITE' ) ) {
	throw new RuntimeException( 'A disposable site is required: a solstice_ table prefix or MWSEO_DISPOSABLE_SITE=1.' );
}
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_set_current_user( 1 );

$checks   = 0;
$failures = array();
function df_check( $ok, $label ) {
	global $checks, $failures;
	++$checks;
	if ( ! $ok ) {
		$failures[] = $label;
	}
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $label . "\n";
}
function df_cleanup() {
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE post_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_title LIKE 'dfx-%')" );
	$wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_title LIKE 'dfx-%'" );
}
df_cleanup();
register_shutdown_function( 'df_cleanup' );

$old_tz = get_option( 'timezone_string' );
update_option( 'timezone_string', 'Europe/Amsterdam' );
register_shutdown_function( static function () use ( $old_tz ) {
	update_option( 'timezone_string', $old_tz );
} );

// name => [ post_date (site time), post_date_gmt, status ]. Amsterdam is UTC+1 until 29 March 2026, then UTC+2.
$seed = array(
	'before'          => array( '2026-02-28 23:59:59', '2026-02-28 22:59:59', 'publish' ),
	'first-midnight'  => array( '2026-03-01 00:00:00', '2026-02-28 23:00:00', 'publish' ),
	'first-gmt-prev'  => array( '2026-03-01 01:00:00', '2026-03-01 00:00:00', 'publish' ),
	'last-2359'       => array( '2026-03-31 23:59:59', '2026-03-31 21:59:59', 'publish' ),
	'next-midnight'   => array( '2026-04-01 00:00:00', '2026-03-31 22:00:00', 'publish' ),
	'next-gmt-inside' => array( '2026-04-01 00:30:00', '2026-03-31 22:30:00', 'publish' ),
	'draft-march'     => array( '2026-03-15 10:00:00', '0000-00-00 00:00:00', 'draft' ),
	'future-march'    => array( '2026-03-20 09:00:00', '2026-03-20 08:00:00', 'future' ),
	'leap'            => array( '2024-02-29 12:00:00', '2024-02-29 11:00:00', 'publish' ),
);
$ids = array();
foreach ( $seed as $name => $row ) {
	$wpdb->insert(
		$wpdb->posts,
		array(
			'post_author'       => 1,
			'post_date'         => $row[0],
			'post_date_gmt'     => $row[1],
			'post_content'      => 'x',
			'post_title'        => 'dfx-' . $name,
			'post_excerpt'      => '',
			'post_status'       => $row[2],
			'post_name'         => 'dfx-' . $name,
			'to_ping'           => '',
			'pinged'            => '',
			'post_modified'     => '2026-12-01 10:00:00',
			'post_modified_gmt' => '2026-12-01 09:00:00',
			'post_content_filtered' => '',
			'post_type'         => 'post',
		)
	);
	$ids[ $name ] = (int) $wpdb->insert_id;
}
// One post with an SEO title, to check the date filter combines with "No SEO title set".
update_post_meta( $ids['last-2359'], '_mwseo_title', 'Has a title' );

/** All IDs over every page of a request, plus the reported total and the notice. */
function df_run( array $raw ) {
	global $wpdb;
	$raw  += array( 's' => 'dfx-', 'post_status' => 'any', 'per_page' => 2 );
	$args  = MWSEO_Overview::parse_request( $raw );
	$errors = array();
	$first  = MWSEO_Overview::query( $args );
	$errors[] = $wpdb->last_error;
	$all    = array();
	$pages  = max( 1, (int) ceil( $first['total'] / $args['per_page'] ) );
	for ( $p = 1; $p <= $pages; $p++ ) {
		$args['paged'] = $p;
		$all           = array_merge( $all, array_map( 'intval', wp_list_pluck( MWSEO_Overview::query( $args )['rows'], 'ID' ) ) );
		$errors[]      = $wpdb->last_error; // Read after every query, so a later success cannot hide an error.
	}
	return array( 'ids' => $all, 'total' => $first['total'], 'args' => $args, 'error' => implode( ' ', array_filter( $errors ) ) );
}
function df_names( array $ids ) {
	global $seed;
	$by_id = array_flip( $GLOBALS['ids'] );
	$names = array();
	foreach ( $ids as $id ) {
		$names[] = isset( $by_id[ $id ] ) ? $by_id[ $id ] : "other:$id";
	}
	sort( $names );
	return $names;
}
function df_expect( $label, array $raw, array $want, $notice = '' ) {
	$r = df_run( $raw );
	sort( $want );
	$got = df_names( $r['ids'] );
	df_check( $got === $want, "$label: rows " . implode( ',', $got ) . ( $got === $want ? '' : ' (want ' . implode( ',', $want ) . ')' ) );
	df_check( count( $r['ids'] ) === $r['total'] && count( array_unique( $r['ids'] ) ) === count( $r['ids'] ), "$label: count {$r['total']} equals the rows over all pages, no duplicates" );
	df_check( $notice === $r['args']['date_notice'], "$label: notice '" . $r['args']['date_notice'] . "'" );
	df_check( '' === $r['error'], "$label: no database error" );
	return $r;
}

$all = array_keys( $seed );

// Both ends, inclusive days in site time; post_date decides, not post_date_gmt.
df_expect( 'March', array( 'date_from' => '2026-03-01', 'date_to' => '2026-03-31' ),
	array( 'first-midnight', 'first-gmt-prev', 'last-2359', 'draft-march', 'future-march' ) );
df_expect( 'one day', array( 'date_from' => '2026-03-31', 'date_to' => '2026-03-31' ), array( 'last-2359' ) );
df_expect( 'only from', array( 'date_from' => '2026-04-01' ), array( 'next-midnight', 'next-gmt-inside' ) );
df_expect( 'only to', array( 'date_to' => '2026-02-28' ), array( 'before', 'leap' ) );
df_expect( 'leap day', array( 'date_from' => '2024-02-29', 'date_to' => '2024-02-29' ), array( 'leap' ) );
df_expect( 'published only', array( 'date_from' => '2026-03-01', 'date_to' => '2026-03-31', 'post_status' => 'publish' ),
	array( 'first-midnight', 'first-gmt-prev', 'last-2359' ) );
df_expect( 'with No SEO title set', array( 'date_from' => '2026-03-31', 'date_to' => '2026-04-01', 'missing' => array( 'title' ) ),
	array( 'next-midnight', 'next-gmt-inside' ) );
df_expect( 'no dates', array(), $all );

// Ignored, with the reason; never a database error or a guess.
df_expect( 'reversed', array( 'date_from' => '2026-04-01', 'date_to' => '2026-03-01' ), $all, 'reversed' );
foreach ( array( '2026-02-29', '2026-13-01', '2026-1-05', '26-03-01', 'abc', "2026-03-01' OR 1=1 -- ", '2026-03-01 00:00', '0999-01-01' ) as $bad ) {
	df_expect( "invalid from '$bad'", array( 'date_from' => $bad, 'date_to' => '2026-03-31' ), $all, 'invalid' );
}
df_expect( 'invalid to', array( 'date_from' => '2026-03-01', 'date_to' => '2026-04-31' ), $all, 'invalid' );
df_expect( 'array value drops the whole range', array( 'date_from' => array( '2026-03-01' ), 'date_to' => '2026-03-31' ), $all, 'invalid' );
df_expect( 'to 9999-12-31 (no day after it)', array( 'date_from' => '2026-04-01', 'date_to' => '9999-12-31' ), array( 'next-midnight', 'next-gmt-inside' ) );
df_expect( 'from 1000-01-01', array( 'date_from' => '1000-01-01', 'date_to' => '2024-12-31' ), array( 'leap' ) );
df_expect( 'spaces trimmed', array( 'date_from' => ' 2026-04-01 ' ), array( 'next-midnight', 'next-gmt-inside' ) );

// The shareable link carries exactly the same range.
$url = new ReflectionMethod( 'MWSEO_Overview', 'url' );
$url->setAccessible( true );
foreach ( array(
	array( 'date_from' => '2026-03-01', 'date_to' => '2026-03-31' ),
	array( 'date_from' => '2026-04-01' ),
	array( 'date_to' => '2026-02-28', 'missing' => array( 'title', 'desc' ), 'per_page' => 50 ),
	array( 'date_from' => 'abc' ),
) as $raw ) {
	$args = MWSEO_Overview::parse_request( $raw + array( 's' => 'dfx-' ) );
	parse_str( (string) wp_parse_url( $url->invoke( null, $args ), PHP_URL_QUERY ), $query );
	$again = MWSEO_Overview::parse_request( $query );
	$same  = $again['date_from'] === $args['date_from'] && $again['date_to'] === $args['date_to'] && $again['missing'] === $args['missing'] && $again['per_page'] === $args['per_page'];
	df_check( $same && '' === $again['date_notice'], 'link round trip: ' . http_build_query( $raw ) );
}

// What the page says.
function df_render( array $get ) {
	$_GET = $get + array( 'page' => MWSEO_Overview::PAGE, 's' => 'dfx-', 'post_status' => 'any' );
	ob_start();
	MWSEO_Overview::render();
	return ob_get_clean();
}
$html = df_render( array( 'date_from' => '2026-03-01', 'date_to' => '2026-03-31' ) );
df_check( false !== strpos( $html, 'Filtered by publication date, sorted by last modified.' ), 'page: active filter says what it filters and how it sorts' );
df_check( false !== strpos( $html, 'name="date_from" value="2026-03-01"' ) && false !== strpos( $html, 'name="date_to" value="2026-03-31"' ), 'page: the form keeps both dates' );
df_check( preg_match( '/<a href="([^"]+)">Link to this view<\/a>/', $html, $m ) && false !== strpos( html_entity_decode( $m[1] ), 'date_from=2026-03-01' ) && false !== strpos( html_entity_decode( $m[1] ), 'date_to=2026-03-31' ), 'page: the Link to this view anchor itself carries the dates' );
df_check( false !== strpos( $html, '5 posts' ), 'page: count shown for the range' );
$html = df_render( array( 'date_from' => '2026-02-30' ) );
df_check( false !== strpos( $html, 'The date filter was not applied: enter dates as YYYY-MM-DD.' ), 'page: invalid date explained' );
df_check( false !== strpos( $html, 'name="date_from" value=""' ), 'page: the invalid value is not echoed back' );
$html = df_render( array( 'date_from' => '2026-04-01', 'date_to' => '2026-03-01' ) );
df_check( false !== strpos( $html, 'The date filter was not applied: the start date is after the end date.' ), 'page: reversed range explained' );
$html = df_render( array() );
df_check( false === strpos( $html, 'mwseo-overview__date-note' ), 'page: no date line without a date filter' );

// Follow the links the page renders, as a browser does: the request URL is set, so anything that copies
// the current query string (as paginate_links() does) would show up here.
function df_page_links( $html ) {
	if ( ! preg_match( '/<nav class="mwseo-overview__pages"[^>]*>(.*?)<\/nav>/s', $html, $nav ) ) {
		return array();
	}
	preg_match_all( '/href="([^"]+)"/', $nav[1], $m );
	return array_unique( array_map( 'html_entity_decode', $m[1] ) );
}
function df_visit( $url ) {
	$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
	parse_str( $query, $get );
	$_SERVER['REQUEST_URI'] = '/wp-admin/admin.php?' . $query;
	$_GET                   = $get;
	ob_start();
	MWSEO_Overview::render();
	return ob_get_clean();
}
function df_page_ids( $html ) {
	preg_match_all( '/ID (\d+)<\/span>|>\s*ID (\d+)\s*</', $html, $m );
	return array_map( 'intval', array_filter( array_merge( $m[1], $m[2] ) ) );
}
// A valid range over several pages: every page link keeps the range, and walking them gives each row once.
$start = admin_url( 'admin.php' ) . '?page=' . MWSEO_Overview::PAGE . '&s=dfx-&post_status=any&per_page=2&date_from=2026-03-01&date_to=2026-03-31';
$todo  = array( $start );
$seen  = array();
$rows  = array();
while ( $todo ) {
	$url = array_shift( $todo );
	parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $q );
	$key = isset( $q['paged'] ) ? (int) $q['paged'] : 1; // The start URL and the "1" link are the same page.
	if ( isset( $seen[ $key ] ) ) {
		continue;
	}
	$seen[ $key ] = true;
	$html         = df_visit( $url );
	$rows         = array_merge( $rows, df_page_ids( $html ) );
	foreach ( df_page_links( $html ) as $next ) {
		parse_str( (string) wp_parse_url( $next, PHP_URL_QUERY ), $q );
		df_check( isset( $q['date_from'], $q['date_to'] ) && '2026-03-01' === $q['date_from'] && '2026-03-31' === $q['date_to'], 'rendered page link keeps the range: ' . $next );
		$todo[] = $next;
	}
}
$want = array( $ids['first-midnight'], $ids['first-gmt-prev'], $ids['last-2359'], $ids['draft-march'], $ids['future-march'] );
sort( $want );
$got = array_values( array_unique( $rows ) );
sort( $got );
df_check( count( $seen ) === 3, 'walked ' . count( $seen ) . ' pages of 2 (5 posts)' );
df_check( $got === $want && count( $rows ) === count( $want ), 'following the rendered links shows each post in the range once' );

// A rejected range: the request URL still holds the bad dates, the rendered links must not.
$html  = df_visit( admin_url( 'admin.php' ) . '?page=' . MWSEO_Overview::PAGE . '&s=dfx-&post_status=any&per_page=2&date_from=2026-02-30&date_to=2026-03-31' );
$links = df_page_links( $html );
df_check( count( $links ) > 0, 'a rejected range still has page links' );
foreach ( $links as $next ) {
	df_check( false === strpos( $next, 'date_' ), 'page link drops the rejected dates: ' . $next );
	$page = df_visit( $next );
	df_check( false === strpos( $page, 'mwseo-overview__date-note' ), 'the linked page shows no date notice' );
}
df_check( preg_match( '/<a href="([^"]+)">Link to this view<\/a>/', $html, $m ) && false === strpos( $m[1], 'date_' ), 'Link to this view drops the rejected dates' );
// Other rejected values (an unknown post type) do not come back through the page links either.
$html = df_visit( admin_url( 'admin.php' ) . '?page=' . MWSEO_Overview::PAGE . '&s=dfx-&post_status=any&per_page=2&post_type=nope' );
foreach ( df_page_links( $html ) as $next ) {
	df_check( false === strpos( $next, 'nope' ), 'page link drops a rejected post type' );
}

echo "WordPress {$wp_version} / PHP " . PHP_VERSION . " / " . $wpdb->db_server_info() . ": $checks checks, " . count( $failures ) . " failures\n";
exit( $failures ? 1 : 0 );
