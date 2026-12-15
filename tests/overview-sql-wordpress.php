<?php
/**
 * SEO Overview: the SQL behind "no SEO title / description / keyphrase set" equals MWSEO_Meta::get(),
 * and the list query paginates, filters and orders correctly.
 *
 *   php tests/overview-sql-wordpress.php /disposable/site/wp-load.php [none|rank|yoast]
 *
 * The mode defines the constant that makes another SEO plugin "active" before WordPress loads, so the
 * three branches of get() are each tested: no other plugin, Rank Math active, Yoast active (deferring).
 * Run it once per mode.
 *
 * Requires real WordPress with the Manny plugin activated on a DISPOSABLE site: a solstice_ table prefix,
 * or MWSEO_DISPOSABLE_SITE=1 set by whoever runs it. Seeds posts directly in the database (title prefix
 * "sx-") and removes them again, also after a failure.
 *
 * Contract: values as the plugins write them (plain strings, NULL and empty included). PHP-serialized
 * values are out of contract, as for the Cornerstone rule.
 */
$mode = isset( $argv[2] ) ? $argv[2] : 'none';
if ( 'rank' === $mode ) {
	define( 'RANK_MATH_VERSION', '99.0' );
} elseif ( 'yoast' === $mode ) {
	define( 'WPSEO_VERSION', '99.0' );
}
require $argv[1];
if ( 0 !== strpos( $wpdb->prefix, 'solstice_' ) && '1' !== getenv( 'MWSEO_DISPOSABLE_SITE' ) ) {
	throw new RuntimeException( 'A disposable site is required: a solstice_ table prefix or MWSEO_DISPOSABLE_SITE=1.' );
}
if ( ! function_exists( 'set_current_screen' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
	require_once ABSPATH . 'wp-admin/includes/screen.php';
}
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_set_current_user( 1 );
$checks   = 0;
$failures = array();
function ov_check( $condition, $label ) {
	global $checks, $failures;
	++$checks;
	if ( ! $condition ) {
		$failures[] = $label;
	}
}
function ov_cleanup() {
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE post_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_title LIKE 'sx-%')" );
	$wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_title LIKE 'sx-%'" );
}
ov_cleanup();
register_shutdown_function( 'ov_cleanup' );
const OV_ABSENT = '__absent__';

/**
 * Seed one post per spec; each spec is [ rows, modified-minute offset, post_type, post_status ].
 * Rows are [ meta_key, value ] in insert order (null = SQL NULL).
 */
function ov_seed( array $specs, $offset ) {
	global $wpdb;
	foreach ( array_chunk( array_keys( $specs ), 500 ) as $chunk ) {
		$rows = array();
		foreach ( $chunk as $i ) {
			$n      = $offset + $i;
			$spec   = $specs[ $i ];
			$mod    = gmdate( 'Y-m-d H:i:s', 1760000000 + 60 * (int) $spec[1] );
			$rows[] = $wpdb->prepare( "(1,%s,%s,'x',%s,'',%s,'closed','closed','',%s,'','',%s,%s,'',0,%s,0,%s,'',0)", $mod, $mod, "sx-$n", $spec[3], "sx-$n", $mod, $mod, "http://x/?p=sx$n", $spec[2] );
		}
		$wpdb->query( "INSERT INTO {$wpdb->posts} (post_author,post_date,post_date_gmt,post_content,post_title,post_excerpt,post_status,comment_status,ping_status,post_password,post_name,to_ping,pinged,post_modified,post_modified_gmt,post_content_filtered,post_parent,guid,menu_order,post_type,post_mime_type,comment_count) VALUES " . implode( ',', $rows ) );
	}
	$by_title = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_title LIKE %s", 'sx-%' ) ) as $r ) {
		$by_title[ $r->post_title ] = (int) $r->ID;
	}
	$ids  = array();
	$meta = array();
	foreach ( $specs as $i => $spec ) {
		$id        = $by_title[ 'sx-' . ( $offset + $i ) ];
		$ids[ $i ] = $id;
		foreach ( $spec[0] as $r ) {
			$meta[] = array( $id, $r[0], $r[1] );
		}
	}
	foreach ( array_chunk( $meta, 1000 ) as $chunk ) {
		$vals = array();
		foreach ( $chunk as $m ) {
			$vals[] = null === $m[2] ? $wpdb->prepare( '(%d,%s,NULL)', $m[0], $m[1] ) : $wpdb->prepare( '(%d,%s,%s)', $m[0], $m[1], $m[2] );
		}
		$wpdb->query( "INSERT INTO {$wpdb->postmeta} (post_id,meta_key,meta_value) VALUES " . implode( ',', $vals ) );
	}
	return $ids;
}
function ov_label( $v ) {
	return OV_ABSENT === $v ? '-' : ( null === $v ? 'NULL' : "'" . str_replace( array( "\t", "\n" ), array( '\t', '\n' ), $v ) . "'" );
}
// IDs among $ids for which the SQL rule says "set".
function ov_sql_set( array $ids, $field ) {
	global $wpdb;
	$list = implode( ',', array_map( 'intval', $ids ) );
	return array_flip( array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE ID IN ($list) AND " . MWSEO_Overview::set_sql( $field, "{$wpdb->posts}.ID" ) ) ) );
}
function ov_fresh( array $ids ) {
	wp_cache_flush();
	update_meta_cache( 'post', $ids );
}

fwrite( STDERR, "mode: $mode (rank_math_active=" . var_export( MWSEO_Compat::rank_math_active(), true ) . ', owns_title_fields=' . var_export( MWSEO_Compat::owns_title_fields(), true ) . ")\n" );

// ---- 1. Every combination of stored values across the three keys, per field ----------------------
$own_states   = array( OV_ABSENT, null, '', ' ', '0', 'x' );
$other_states = array( OV_ABSENT, null, '', ' ', 'x', '%title% %sep%' );
$rank_focus   = array( OV_ABSENT, null, '', ' ', 'x', 'a, b', ',', ' , x', ', x', 'x,', "\t", ' ,x', ",,\t ,", '0' );
$field_defs   = array(
	'title' => array( '_mwseo_title', '_yoast_wpseo_title', 'rank_math_title', $other_states, $other_states ),
	'desc'  => array( '_mwseo_desc', '_yoast_wpseo_metadesc', 'rank_math_description', $other_states, $other_states ),
	'focus' => array( '_mwseo_focus', '_yoast_wpseo_focuskw', 'rank_math_focus_keyword', $other_states, $rank_focus ),
);
$offset = 0;
foreach ( $field_defs as $field => $def ) {
	$specs  = array();
	$labels = array();
	foreach ( $own_states as $o ) {
		foreach ( $def[3] as $y ) {
			foreach ( $def[4] as $r ) {
				$rows = array();
				foreach ( array( $o, $y, $r ) as $k => $v ) {
					if ( OV_ABSENT !== $v ) {
						$rows[] = array( $def[ $k ], $v );
					}
				}
				$rows[]   = array( '_edit_lock', '1' );
				$specs[]  = array( $rows, 0, 'post', 'publish' );
				$labels[] = 'own=' . ov_label( $o ) . ' yoast=' . ov_label( $y ) . ' rank=' . ov_label( $r );
			}
		}
	}
	$ids = ov_seed( $specs, $offset );
	$offset += count( $specs ) + 10;
	ov_fresh( $ids );
	$sql       = ov_sql_set( $ids, $field );
	$divergent = array();
	$truth_set = 0;
	$bad_src   = array();
	foreach ( $ids as $i => $id ) {
		$value  = MWSEO_Meta::get( $id, $field );
		$truth  = '' !== $value;
		$truth_set += $truth ? 1 : 0;
		if ( $truth !== isset( $sql[ $id ] ) ) {
			$divergent[] = $labels[ $i ] . ' get()=' . json_encode( $value );
		}
		if ( $truth ) {
			// The label shown next to a value names a key that really holds something.
			$source = MWSEO_Overview::source( $id, $field );
			$key    = array( 'own' => $def[0], 'yoast' => $def[1], 'rank' => $def[2] )[ $source ];
			if ( '' === get_post_meta( $id, $key, true ) ) {
				$bad_src[] = $labels[ $i ] . ' source=' . $source;
			}
		}
	}
	ov_check( $truth_set > count( $ids ) / 5 && $truth_set < count( $ids ) - 5, "cube $field: not trivially all set or all empty ($truth_set of " . count( $ids ) . ')' );
	ov_check( ! $divergent, "cube $field: SQL equals get() for every combination; " . count( $divergent ) . ' of ' . count( $ids ) . ' divergent, e.g. ' . implode( ' | ', array_slice( $divergent, 0, 4 ) ) );
	ov_check( ! $bad_src, "cube $field: the shown source holds a value; " . count( $bad_src ) . ' wrong, e.g. ' . implode( ' | ', array_slice( $bad_src, 0, 3 ) ) );
}

// ---- 2. Duplicate rows (first row = lowest meta_id decides) and case-variant keys ------------------
$specs  = array();
$labels = array();
foreach ( $field_defs as $field => $def ) {
	foreach ( array( 0, 1, 2 ) as $dup_key ) {
		foreach ( array( array( '', 'x' ), array( 'x', '' ), array( null, 'x' ), array( 'x', null ) ) as $pair ) {
			foreach ( array( 'alone', 'others filled', 'others empty' ) as $mode_other ) {
				$rows = array();
				foreach ( array( 0, 1, 2 ) as $k ) {
					if ( $k === $dup_key ) {
						$rows[] = array( $def[ $k ], $pair[0] );
						$rows[] = array( $def[ $k ], $pair[1] );
					} elseif ( 'others filled' === $mode_other ) {
						$rows[] = array( $def[ $k ], 'z' );
					} elseif ( 'others empty' === $mode_other ) {
						$rows[] = array( $def[ $k ], '' );
					}
				}
				$specs[]  = array( $rows, 0, 'post', 'publish' );
				$labels[] = "$field dup key $dup_key " . ov_label( $pair[0] ) . ',' . ov_label( $pair[1] ) . " ($mode_other)";
			}
		}
		// A key that differs only in letter case is a different key for get().
		$specs[]  = array( array( array( strtoupper( $def[0] ), 'x' ) ), 0, 'post', 'publish' );
		$labels[] = "$field upper-case own key only";
		$specs[]  = array( array( array( ucfirst( $def[1] ), 'x' ) ), 0, 'post', 'publish' );
		$labels[] = "$field capitalised Yoast key only";
		$specs[]  = array( array( array( strtoupper( $def[2] ), 'x' ) ), 0, 'post', 'publish' );
		$labels[] = "$field upper-case Rank Math key only";
	}
}
$ids = ov_seed( $specs, $offset );
$offset += count( $specs ) + 10;
ov_fresh( $ids );
$sets = array();
foreach ( array_keys( $field_defs ) as $field ) {
	$sets[ $field ] = ov_sql_set( $ids, $field );
}
$divergent = array();
foreach ( $ids as $i => $id ) {
	foreach ( array_keys( $field_defs ) as $field ) {
		$truth = '' !== MWSEO_Meta::get( $id, $field );
		if ( $truth !== isset( $sets[ $field ][ $id ] ) ) {
			$divergent[] = $labels[ $i ] . " [$field] get()=" . json_encode( $truth );
		}
	}
}
ov_check( ! $divergent, 'duplicates and key case: SQL equals get() for every post and field; ' . count( $divergent ) . ' divergent, e.g. ' . implode( ' | ', array_slice( $divergent, 0, 4 ) ) );

// ---- 3. The list query: filters, search, status, type, pagination, order --------------------------
mt_srand( 20261215 );
$value_pool = array( OV_ABSENT, OV_ABSENT, null, '', ' ', 'x', 'a, b' );
$specs      = array();
$types      = array( 'post', 'post', 'post', 'page' );
$statuses   = array( 'publish', 'publish', 'publish', 'draft', 'private' );
for ( $n = 0; $n < 1500; $n++ ) {
	$rows = array();
	foreach ( $field_defs as $field => $def ) {
		foreach ( array( 0, 1, 2 ) as $k ) {
			$v = $value_pool[ mt_rand( 0, count( $value_pool ) - 1 ) ];
			if ( OV_ABSENT !== $v ) {
				$rows[] = array( $def[ $k ], $v );
			}
		}
	}
	$specs[] = array( $rows, mt_rand( 0, 40 ), $types[ mt_rand( 0, 3 ) ], $statuses[ mt_rand( 0, 4 ) ] ); // Few distinct modified times: ties must break on ID.
}
$ids = ov_seed( $specs, $offset );
$offset += count( $specs ) + 10;
ov_fresh( $ids );
$id_info = array();
foreach ( $ids as $i => $id ) {
	$id_info[ $id ] = array(
		'type'   => $specs[ $i ][2],
		'status' => $specs[ $i ][3],
		'mod'    => $specs[ $i ][1],
		'set'    => array(),
	);
	foreach ( array_keys( $field_defs ) as $field ) {
		$id_info[ $id ]['set'][ $field ] = '' !== MWSEO_Meta::get( $id, $field );
	}
}
// Expected list for a request: the real getter decides, sorted like the page sorts.
function ov_expected( array $info, array $req ) {
	$out = array();
	foreach ( $info as $id => $i ) {
		if ( ( '' !== $req['post_type'] && $i['type'] !== $req['post_type'] ) ) {
			continue;
		}
		if ( 'any' === $req['post_status'] ? ! in_array( $i['status'], array( 'publish', 'draft', 'pending', 'future', 'private' ), true ) : $i['status'] !== $req['post_status'] ) {
			continue;
		}
		foreach ( $req['missing'] as $field ) {
			if ( $i['set'][ $field ] ) {
				continue 2;
			}
		}
		$out[ $id ] = $i['mod'];
	}
	uksort(
		$out,
		static function ( $a, $b ) use ( $out ) {
			return $out[ $a ] === $out[ $b ] ? $b <=> $a : $out[ $b ] <=> $out[ $a ];
		}
	);
	return array_keys( $out );
}
// All pages of a request, restricted to our seeded posts through the search.
function ov_all_pages( array $req ) {
	$all   = array();
	$first = null;
	for ( $p = 1; $p <= 400; $p++ ) {
		$r = MWSEO_Overview::query( array_merge( $req, array( 'paged' => $p ) ) );
		if ( null === $first ) {
			$first = $r['total'];
		}
		foreach ( $r['rows'] as $row ) {
			$all[] = (int) $row->ID;
		}
		if ( count( $r['rows'] ) < $req['per_page'] ) {
			break;
		}
	}
	return array( $all, $first );
}
$subsets = array( array(), array( 'title' ), array( 'desc' ), array( 'focus' ), array( 'title', 'desc' ), array( 'title', 'focus' ), array( 'desc', 'focus' ), array( 'title', 'desc', 'focus' ) );
$bad_list = array();
foreach ( $subsets as $subset ) {
	foreach ( array( array( '', 'publish' ), array( 'post', 'publish' ), array( 'page', 'any' ), array( '', 'draft' ) ) as $tp ) {
		$req = MWSEO_Overview::parse_request( array( 'post_type' => $tp[0], 'post_status' => $tp[1], 'missing' => $subset, 's' => 'sx-', 'per_page' => 50 ) );
		list( $got, $total ) = ov_all_pages( $req );
		$want = ov_expected( array_intersect_key( $id_info, array_flip( $ids ) ), $req );
		// Posts of the earlier cubes also match "sx-" and the type/status; keep the comparison to this batch.
		$got_batch = array_values( array_filter( $got, static function ( $id ) use ( $id_info ) { return isset( $id_info[ $id ] ); } ) );
		if ( $got_batch !== $want ) {
			$bad_list[] = json_encode( array( $tp, $subset ) ) . ' got ' . count( $got_batch ) . ' want ' . count( $want );
		}
		if ( count( $got ) !== count( array_unique( $got ) ) ) {
			$bad_list[] = json_encode( array( $tp, $subset ) ) . ' duplicate IDs across pages';
		}
		if ( $total !== count( $got ) ) {
			$bad_list[] = json_encode( array( $tp, $subset ) ) . " total $total differs from rows " . count( $got );
		}
	}
}
ov_check( ! $bad_list, 'list: filters, type, status, order and pages equal the getter; ' . count( $bad_list ) . ' bad, e.g. ' . implode( ' | ', array_slice( $bad_list, 0, 3 ) ) );

// Search: title and ID only, wildcards typed by the user stay literal.
$one = $ids[10];
$r   = MWSEO_Overview::query( MWSEO_Overview::parse_request( array( 's' => (string) $one, 'post_status' => 'any' ) ) );
ov_check( in_array( $one, array_map( 'intval', wp_list_pluck( $r['rows'], 'ID' ) ), true ), 'search: a post ID finds that post' );
foreach ( array( '%', '_', '\\' ) as $wild ) {
	$r = MWSEO_Overview::query( MWSEO_Overview::parse_request( array( 's' => $wild, 'post_status' => 'any' ) ) );
	ov_check( 0 === $r['total'], "search: \"$wild\" is literal, not a wildcard (found {$r['total']})" );
}
$r = MWSEO_Overview::query( MWSEO_Overview::parse_request( array( 's' => "x'; DROP TABLE {$wpdb->posts};--", 'post_status' => 'any' ) ) );
ov_check( 0 === $r['total'] && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE 1=0" ), 'search: quotes and SQL in the search text do nothing' );

// Request cleaning.
$req = MWSEO_Overview::parse_request( array( 'post_type' => 'nav_menu_item', 'post_status' => 'trash', 'missing' => array( 'title', 'bogus', 'title' ), 'per_page' => 99999, 'paged' => -4 ) );
ov_check( '' === $req['post_type'] && 'publish' === $req['post_status'] && array( 'title' ) === $req['missing'] && 100 === $req['per_page'] && 4 === $req['paged'], 'request: unknown type, status and fields fall back; page size capped at 100' );
$req = MWSEO_Overview::parse_request( array( 'per_page' => 0, 'paged' => 'x' ) );
ov_check( 25 === $req['per_page'] && 1 === $req['paged'], 'request: defaults 25 per page, page 1' );

// ---- 4. Rights and rendering ---------------------------------------------------------------------
$old_editor = get_user_by( 'login', 'sx-editor' );
if ( $old_editor ) {
	wp_delete_user( $old_editor->ID );
}
$editor = wp_insert_user( array( 'user_login' => 'sx-editor', 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
wp_set_current_user( $editor );
add_filter( 'wp_die_handler', static function () { return static function ( $message ) { throw new RuntimeException( 'wp_die' ); }; } );
$blocked = false;
ob_start();
try {
	MWSEO_Overview::render();
} catch ( RuntimeException $e ) {
	$blocked = true;
}
ob_end_clean();
ov_check( $blocked, 'rights: an editor cannot render the page (manage_options only)' );
wp_set_current_user( 1 );
wp_delete_user( $editor );
$_GET  = array( 'page' => 'mwseo-overview', 'missing' => array( 'title', 'desc' ), 's' => 'sx-', 'post_status' => 'any', 'per_page' => '25' );
$warns = array();
set_error_handler( static function ( $no, $str ) use ( &$warns ) { $warns[] = $str; return true; } );
ob_start();
MWSEO_Overview::render();
$html = ob_get_clean();
restore_error_handler();
ov_check( ! $warns, 'render: no PHP warnings or notices (' . implode( ' | ', array_slice( $warns, 0, 2 ) ) . ')' );
ov_check( false !== strpos( $html, 'mwseo-overview__table' ) && false !== strpos( $html, 'Not set' ), 'render: the table and "Not set" are on the page' );
ov_check( 1 === preg_match( '/name="missing\[\]" value="title"\s+checked/', $html ) && 1 === preg_match( '/name="missing\[\]" value="desc"\s+checked/', $html ) && 0 === preg_match( '/name="missing\[\]" value="focus"\s+checked/', $html ), 'render: the chosen filters are checked in the form' );
ov_check( false !== strpos( $html, 'page=mwseo-overview' ) && false !== strpos( $html, 'missing%5B0%5D=title' ), 'render: the filters are in the "Link to this view" URL' );
$_GET = array();

// ---- 5. Speed: 20,000 more posts, medians of ten runs -----------------------------------------------
if ( getenv( 'MWSEO_OVERVIEW_BENCH' ) ) {
	$bulk = array();
	for ( $n = 0; $n < 20000; $n++ ) {
		$rows = array();
		foreach ( $field_defs as $field => $def ) {
			foreach ( array( 0, 1, 2 ) as $k ) {
				$v = $value_pool[ mt_rand( 0, count( $value_pool ) - 1 ) ];
				if ( OV_ABSENT !== $v ) {
					$rows[] = array( $def[ $k ], $v );
				}
			}
		}
		$rows[] = array( '_edit_lock', '1' );
		$rows[] = array( '_thumbnail_id', '5' );
		$bulk[] = array( $rows, mt_rand( 0, 100000 ), 'post', 'publish' );
	}
	ov_seed( $bulk, $offset );
	$total_posts = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish'" );
	foreach ( array( array(), array( 'title' ), array( 'desc' ), array( 'focus' ), array( 'title', 'desc', 'focus' ) ) as $subset ) {
		$req   = MWSEO_Overview::parse_request( array( 'missing' => $subset, 'per_page' => 25 ) );
		$times = array();
		for ( $i = 0; $i < 10; $i++ ) {
			$t = microtime( true );
			MWSEO_Overview::query( $req );
			$times[] = microtime( true ) - $t;
		}
		sort( $times );
		fwrite( STDERR, sprintf( "bench %-22s median %.3fs (first %.3fs) over %d published posts\n", $subset ? implode( '+', $subset ) : 'no filter', ( $times[4] + $times[5] ) / 2, $times[0], $total_posts ) );
	}
}

echo count( $failures ) ? "FAIL\n" : "PASS\n";
foreach ( $failures as $f ) {
	echo "FAIL $f\n";
}
echo "$checks checks, " . count( $failures ) . " failures (mode $mode)\n";
exit( count( $failures ) ? 1 : 0 );
