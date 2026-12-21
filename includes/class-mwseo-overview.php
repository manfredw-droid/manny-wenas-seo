<?php
defined( 'ABSPATH' ) || exit;
/**
 * SEO Overview: a read-only list of the SEO title, meta description and focus keyphrase of every post.
 *
 * The writer decides; this screen only shows what is stored and lets the writer find posts where a
 * field is not set. It scores nothing, advises nothing and changes nothing.
 *
 * "Set" means the same thing as MWSEO_Meta::get() returning a non-empty string. The filters use an SQL
 * mirror of that rule (which key counts, and whether it holds a value), so a filtered, paginated list
 * never has to fetch rows only to throw them away. tests/overview-sql-wordpress.php proves the mirror
 * equal to get() on every combination of stored values.
 *
 * @package MannyWenasSEO
 */

/**
 * Admin page and queries behind the SEO Overview.
 */
class MWSEO_Overview {

	const PAGE         = 'mwseo-overview';
	const PER_PAGE     = 25;
	const MAX_PER_PAGE = 100;

	/**
	 * Fields the filters can ask about, in column order.
	 */
	const FIELDS = array( 'title', 'desc', 'focus' );

	/**
	 * Observations the filters can ask about. They look at the SEO title and meta description stored by
	 * Manny Wenas SEO itself (the first row of the key, as get_post_meta() reads it), measured in characters.
	 *
	 * - variables:    a title or description still holding a template variable such as %sep% or %sitename%.
	 * - title_length: a stored title longer than TITLE_MAX, which search results may cut off.
	 * - desc_length:  a stored description longer than DESC_MAX, which search results may cut off.
	 * - title_short:  a stored title shorter than TITLE_SHORT, most likely a field left half filled in.
	 * - desc_short:   a stored description shorter than DESC_SHORT, for the same reason.
	 *
	 * These are observations, not targets: there is no ideal band, and nothing between the short and the
	 * long end is flagged. The short limits sit low on purpose, so a title that is simply brief never
	 * falls under them. The key names title_length and desc_length stay as they were in 1.3.0 so saved
	 * filtered URLs keep working. A field that is not set is not a length matter: the "not set" filters
	 * already find those. Search engines cut by width, not by characters, so the numbers are a guide.
	 */
	const CHECKS = array( 'variables', 'title_length', 'desc_length', 'title_short', 'desc_short' );

	const TITLE_MAX   = 60;
	const DESC_MAX    = 155;
	const TITLE_SHORT = 20;
	const DESC_SHORT  = 70;

	/**
	 * Hook suffix of the page.
	 *
	 * @var string
	 */
	private static $page_hook = '';

	/**
	 * Hooks. Admin only: nothing runs on the front end.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_page' ), 21 );
	}

	/**
	 * Submenu under the Manny Wenas SEO menu.
	 */
	public static function register_page() {
		self::$page_hook = add_submenu_page(
			'mwseo',
			__( 'SEO Overview', 'manny-wenas-seo' ),
			__( 'SEO Overview', 'manny-wenas-seo' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
		MWSEO_Admin::register_screen( self::$page_hook );
	}

	/**
	 * Post types this screen lists: the ones the plugin is switched on for.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = (array) MWSEO_Options::get( 'post_types', array( 'post', 'page' ) );
		return array_values( array_filter( $types, 'post_type_exists' ) );
	}

	/**
	 * Statuses that can be chosen, label by slug.
	 *
	 * @return array<string, string>
	 */
	public static function statuses() {
		$out = array();
		foreach ( array( 'publish', 'draft', 'pending', 'future', 'private' ) as $status ) {
			$object        = get_post_status_object( $status );
			$out[ $status ] = $object ? $object->label : $status;
		}
		return $out;
	}

	/**
	 * Clean the request. Anything unknown falls back to the default, so a hand-edited URL cannot widen the query.
	 *
	 * @param array $raw Raw request values (normally $_GET).
	 * @return array
	 */
	public static function parse_request( array $raw ) {
		$types = self::post_types();
		$type  = isset( $raw['post_type'] ) ? sanitize_key( $raw['post_type'] ) : '';
		if ( ! in_array( $type, $types, true ) ) {
			$type = '';
		}
		$status = isset( $raw['post_status'] ) ? sanitize_key( $raw['post_status'] ) : 'publish';
		if ( 'any' !== $status && ! array_key_exists( $status, self::statuses() ) ) {
			$status = 'publish';
		}
		$missing = array();
		if ( isset( $raw['missing'] ) ) {
			foreach ( (array) $raw['missing'] as $field ) {
				$field = sanitize_key( $field );
				if ( in_array( $field, self::FIELDS, true ) ) {
					$missing[ $field ] = $field;
				}
			}
		}
		$checks = array();
		if ( isset( $raw['check'] ) ) {
			foreach ( (array) $raw['check'] as $check ) {
				$check = sanitize_key( $check );
				if ( in_array( $check, self::CHECKS, true ) ) {
					$checks[ $check ] = $check;
				}
			}
		}
		$per_page = isset( $raw['per_page'] ) ? absint( $raw['per_page'] ) : self::PER_PAGE;
		if ( $per_page < 1 ) {
			$per_page = self::PER_PAGE;
		}
		list( $date_from, $date_to, $date_notice ) = self::parse_dates( $raw );
		return array(
			'post_type'   => $type,
			'post_status' => $status,
			's'           => isset( $raw['s'] ) ? trim( sanitize_text_field( $raw['s'] ) ) : '',
			'missing'     => array_values( $missing ),
			'checks'      => array_values( $checks ),
			'paged'      => isset( $raw['paged'] ) ? max( 1, absint( $raw['paged'] ) ) : 1,
			'per_page'    => min( self::MAX_PER_PAGE, $per_page ),
			'date_from'   => $date_from,
			'date_to'     => $date_to,
			'date_notice' => $date_notice,
		);
	}

	/**
	 * The publication date range: inclusive calendar days, as typed (YYYY-MM-DD).
	 *
	 * Either end may be left empty. A value that is not a real date, or a start after the end, drops the
	 * whole date filter rather than guessing; the notice says why.
	 *
	 * @param array $raw Raw request values.
	 * @return array{0: string, 1: string, 2: string} From, to, and '' or 'invalid' / 'reversed'.
	 */
	private static function parse_dates( array $raw ) {
		$dates   = array();
		$invalid = false;
		foreach ( array( 'date_from', 'date_to' ) as $key ) {
			if ( ! isset( $raw[ $key ] ) ) {
				$dates[] = '';
				continue;
			}
			// Anything but a string (date_from[]=…) is not a date either.
			$value = is_string( $raw[ $key ] ) ? trim( $raw[ $key ] ) : null;
			if ( null === $value || ( '' !== $value && null === self::date_value( $value ) ) ) {
				$invalid = true;
			}
			$dates[] = $value;
		}
		if ( $invalid ) {
			return array( '', '', 'invalid' );
		}
		if ( '' !== $dates[0] && '' !== $dates[1] && $dates[0] > $dates[1] ) {
			return array( '', '', 'reversed' );
		}
		return array( $dates[0], $dates[1], '' );
	}

	/**
	 * A strict YYYY-MM-DD calendar date, or null. 2026-02-30 and 2026-2-3 are not dates.
	 *
	 * @param string $value Typed value.
	 * @return DateTimeImmutable|null Midnight of that day (the time zone is irrelevant: only the date is used).
	 */
	private static function date_value( $value ) {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) || (int) $m[1] < 1000 ) {
			return null;
		}
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, new DateTimeZone( 'UTC' ) );
		return $date ? $date : null;
	}

	/**
	 * Meta keys that can supply a field: our own and those of Yoast SEO and Rank Math.
	 *
	 * @param string $key Field key (title, desc, focus).
	 * @return array{own: string, yoast: string, rank: string}
	 */
	private static function field_keys( $key ) {
		$fields = MWSEO_Meta::fields();
		$def    = $fields[ $key ];
		return array(
			'own'   => '_mwseo_' . $key,
			'yoast' => $def[1],
			'rank'  => $def[2],
		);
	}

	/**
	 * "This key has a row that satisfies $extra", looking at the first row (lowest meta_id) only.
	 *
	 * get_post_meta() reads the first row of a key, so every value test does the same. Keys are matched as
	 * PHP does, case-sensitively, although the database compares them case-insensitively: the plain
	 * equality can use the index, the BINARY equality makes it exact.
	 *
	 * @param string $alias    Unique table alias.
	 * @param string $meta_key Exact meta key.
	 * @param string $extra    Extra condition on the alias, without placeholders.
	 * @param string $id_sql   Post ID column.
	 * @param bool   $first    Look at the first row only (false: any row of the key).
	 * @return string
	 */
	private static function row_sql( $alias, $meta_key, $extra, $id_sql, $first = true ) {
		global $wpdb;
		$earlier = $first
			? " AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} AS {$alias}e WHERE {$alias}e.post_id = {$alias}.post_id AND {$alias}e.meta_key = %s AND BINARY {$alias}e.meta_key = %s AND {$alias}e.meta_id < {$alias}.meta_id )"
			: '';
		$params  = $first ? array( $meta_key, $meta_key, $meta_key, $meta_key ) : array( $meta_key, $meta_key );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- table and alias names are fixed; values are placeholders.
		return $wpdb->prepare( "EXISTS ( SELECT 1 FROM {$wpdb->postmeta} AS {$alias} WHERE {$alias}.post_id = {$id_sql} AND {$alias}.meta_key = %s AND BINARY {$alias}.meta_key = %s{$extra}{$earlier} )", $params );
	}

	/**
	 * SQL condition that is true exactly when MWSEO_Meta::get( $id, $key ) is a non-empty string.
	 *
	 * The rules of get(), mirrored:
	 * - title and description, when another plugin owns them (Rank Math active, or Yoast deferring): only that
	 *   plugin is asked (Rank Math, else Yoast). A value there is the effective one; without a value there, our
	 *   own value is used. So the field is set when either holds a value.
	 * - everything else: if our own key exists it alone decides, an explicit empty value included. If it is
	 *   absent, Yoast's value decides when it has one, otherwise Rank Math's.
	 * - a value counts when it is not the empty string; spaces and "0" are values. WordPress hands back NULL
	 *   meta values as the empty string, so they do not count.
	 * - Rank Math stores several keyphrases comma-separated; only the first counts, and when that first part is
	 *   blank the keyphrase reads as empty. Titles with %variables% are rendered, which never empties them.
	 *
	 * Contract: values as the plugins write them (plain strings, NULL and empty included). PHP-serialized
	 * values are out of contract, as for the Cornerstone rule.
	 *
	 * @param string $key    Field key: title, desc or focus.
	 * @param string $id_sql Post ID column, for example "wp_posts.ID".
	 * @return string
	 */
	public static function set_sql( $key, $id_sql ) {
		$k = self::field_keys( $key );
		$a = 'mwo_' . $key . '_';

		$non_empty = static function ( $alias ) {
			return " AND BINARY {$alias}.meta_value <> ''";
		};
		$own_ok    = self::row_sql( $a . 'o', $k['own'], $non_empty( $a . 'o' ), $id_sql );

		if ( in_array( $key, array( 'title', 'desc' ), true ) && MWSEO_Compat::owns_title_fields() ) {
			$other_key = MWSEO_Compat::rank_math_active() ? $k['rank'] : $k['yoast'];
			$other_ok  = self::row_sql( $a . 'x', $other_key, $non_empty( $a . 'x' ), $id_sql );
			return "( {$other_ok} OR {$own_ok} )";
		}

		$own_any  = self::row_sql( $a . 'oa', $k['own'], '', $id_sql, false );
		$yoast_ok = self::row_sql( $a . 'y', $k['yoast'], $non_empty( $a . 'y' ), $id_sql );

		$rank_extra = $non_empty( $a . 'r' );
		if ( 'focus' === $key ) {
			// Several keyphrases: the first part counts (strtok skips leading commas), trimmed as PHP trim() does.
			$r           = $a . 'r';
			$first       = "SUBSTRING_INDEX( TRIM( LEADING ',' FROM {$r}.meta_value ), ',', 1 )";
			$bare        = "REPLACE( REPLACE( REPLACE( REPLACE( REPLACE( REPLACE( {$first}, ' ', '' ), CHAR(9), '' ), CHAR(10), '' ), CHAR(13), '' ), CHAR(0), '' ), CHAR(11), '' )";
			$rank_extra .= " AND ( LOCATE( ',', {$r}.meta_value ) = 0 OR BINARY {$bare} <> '' )";
		}
		$rank_ok = self::row_sql( $a . 'r', $k['rank'], $rank_extra, $id_sql );

		return "( {$own_ok} OR ( NOT {$own_any} AND ( {$yoast_ok} OR {$rank_ok} ) ) )";
	}

	/**
	 * WHERE clause for a cleaned request (see parse_request()).
	 *
	 * @param array $args Cleaned request.
	 * @return string
	 */
	private static function where_sql( array $args ) {
		global $wpdb;
		$types = '' !== $args['post_type'] ? array( $args['post_type'] ) : self::post_types();
		if ( ! $types ) {
			return '1 = 0';
		}
		$statuses = 'any' === $args['post_status'] ? array_keys( self::statuses() ) : array( $args['post_status'] );

		// Every value goes through its own $wpdb->prepare() call with a literal format string; the pieces are
		// joined afterwards, so no prepare() call ever receives a built-up query.
		$in = static function ( array $values ) use ( $wpdb ) {
			$quoted = array();
			foreach ( $values as $value ) {
				$quoted[] = $wpdb->prepare( '%s', $value );
			}
			return implode( ', ', $quoted );
		};
		$where   = array();
		$where[] = "{$wpdb->posts}.post_type IN ( " . $in( $types ) . ' )';
		$where[] = "{$wpdb->posts}.post_status IN ( " . $in( $statuses ) . ' )';
		if ( '' !== $args['s'] ) {
			$like = '%' . $wpdb->esc_like( $args['s'] ) . '%';
			if ( ctype_digit( $args['s'] ) ) {
				$where[] = $wpdb->prepare( "( {$wpdb->posts}.ID = %d OR {$wpdb->posts}.post_title LIKE %s )", (int) $args['s'], $like );
			} else {
				$where[] = $wpdb->prepare( "{$wpdb->posts}.post_title LIKE %s", $like );
			}
		}
		// post_date is stored in the site's time zone, so a calendar day of the site is a plain range on it:
		// from 00:00 on the first day up to, not including, 00:00 on the day after the last. No DATE() around
		// the column, so the type_status_date index still applies.
		if ( '' !== $args['date_from'] ) {
			$where[] = $wpdb->prepare( "{$wpdb->posts}.post_date >= %s", $args['date_from'] . ' 00:00:00' );
		}
		if ( '' !== $args['date_to'] ) {
			$next = self::date_value( $args['date_to'] )->modify( '+1 day' );
			// After 9999-12-31 there is no DATETIME: every stored date is before it, so there is no upper bound.
			if ( (int) $next->format( 'Y' ) <= 9999 ) {
				$where[] = $wpdb->prepare( "{$wpdb->posts}.post_date < %s", $next->format( 'Y-m-d' ) . ' 00:00:00' );
			}
		}
		$sql = implode( ' AND ', $where );
		foreach ( $args['missing'] as $field ) {
			$sql .= ' AND NOT ' . self::set_sql( $field, "{$wpdb->posts}.ID" );
		}
		foreach ( ! empty( $args['checks'] ) ? $args['checks'] : array() as $check ) {
			$sql .= ' AND ' . self::check_sql( $check, "{$wpdb->posts}.ID" );
		}
		return $sql;
	}

	/**
	 * SQL condition for one observation (see CHECKS). Looks at our own stored values only.
	 *
	 * Lengths are counted in characters (CHAR_LENGTH), the way mb_strlen() counts a UTF-8 string. The % signs
	 * are doubled because the pieces go through $wpdb->prepare() as a format string.
	 *
	 * @param string $check  One of CHECKS.
	 * @param string $id_sql Post ID column, for example "wp_posts.ID".
	 * @return string
	 */
	public static function check_sql( $check, $id_sql ) {
		$length = static function ( $field, $limit, $operator ) use ( $id_sql ) {
			$a     = 'mwo_chk_' . $field . ( '<' === $operator ? '_short' : '' );
			$extra = " AND BINARY {$a}.meta_value <> '' AND CHAR_LENGTH( {$a}.meta_value ) {$operator} " . (int) $limit;
			return self::row_sql( $a, '_mwseo_' . $field, $extra, $id_sql );
		};
		if ( 'title_short' === $check ) {
			return $length( 'title', self::TITLE_SHORT, '<' );
		}
		if ( 'desc_short' === $check ) {
			return $length( 'desc', self::DESC_SHORT, '<' );
		}
		if ( 'title_length' === $check ) {
			return $length( 'title', self::TITLE_MAX, '>' );
		}
		if ( 'desc_length' === $check ) {
			return $length( 'desc', self::DESC_MAX, '>' );
		}
		// A variable is %name% with letters, digits or underscores only, so "50% off, 100% sure" is not one.
		// The SEO title is a template: %%title%%, %%sitename%%, %%tagline%% and %%sep%% are its own variables and
		// are filled in when the page is output, so they are not leftovers. The description is used as written,
		// so any variable in it is one.
		$parts = array();
		foreach ( array( 'title', 'desc' ) as $field ) {
			$a     = 'mwo_var_' . $field;
			$value = "{$a}.meta_value";
			if ( 'title' === $field ) {
				foreach ( array( 'title', 'sitename', 'tagline', 'sep' ) as $known ) {
					// Built from CHAR(37), so no percent sign has to survive prepare() (it reads %%s as a placeholder).
					$value = "REPLACE( {$value}, CONCAT( CHAR(37), CHAR(37), '{$known}', CHAR(37), CHAR(37) ), '' )";
				}
			}
			$parts[] = self::row_sql( $a, '_mwseo_' . $field, " AND {$value} REGEXP '%%[A-Za-z0-9_]+%%'", $id_sql );
		}
		return '( ' . implode( ' OR ', $parts ) . ' )';
	}

	/**
	 * Run the list query: one page of posts, newest change first, and the total.
	 *
	 * @param array $args Cleaned request.
	 * @return array{rows: object[], total: int, paged: int}
	 */
	public static function query( array $args ) {
		global $wpdb;
		$where = self::where_sql( $args );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the WHERE clause was prepared above: where_sql() passes every value through $wpdb->prepare(). The count and the page must come from the database (they depend on post meta and filters), and an admin overview has to show the state right after a save, so nothing is cached.
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE {$where}" );
		// A page number past the end falls back to the last page, so the count runs once.
		$pages  = max( 1, (int) ceil( $total / $args['per_page'] ) );
		$paged  = min( $args['paged'], $pages );
		$offset = ( $paged - 1 ) * $args['per_page'];
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title, post_status, post_type, post_modified FROM {$wpdb->posts} WHERE {$where} ORDER BY post_modified DESC, ID DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				$args['per_page'],
				$offset
			)
		);
		// phpcs:enable
		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
			'paged' => $paged,
		);
	}

	/**
	 * Which plugin supplied a field's effective value. Only meaningful when get() is non-empty.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Field key.
	 * @return string 'own', 'yoast' or 'rank'.
	 */
	public static function source( $post_id, $key ) {
		$k = self::field_keys( $key );
		if ( in_array( $key, array( 'title', 'desc' ), true ) && MWSEO_Compat::owns_title_fields() ) {
			$other = MWSEO_Compat::rank_math_active() ? 'rank' : 'yoast';
			return self::has_value( get_post_meta( $post_id, $k[ $other ], true ) ) ? $other : 'own';
		}
		if ( metadata_exists( 'post', $post_id, $k['own'] ) ) {
			return 'own';
		}
		return self::has_value( get_post_meta( $post_id, $k['yoast'], true ) ) ? 'yoast' : 'rank';
	}

	/**
	 * Does a stored value count as there? The test get() applies to another plugin's value.
	 *
	 * @param mixed $value Stored value.
	 * @return bool
	 */
	private static function has_value( $value ) {
		return '' !== $value && false !== $value && array() !== $value;
	}

	/**
	 * Name of a source for the small label next to a value.
	 *
	 * @param string $source 'own', 'yoast' or 'rank'.
	 * @return string
	 */
	private static function source_label( $source ) {
		$labels = array(
			'own'   => __( 'Manny Wenas SEO', 'manny-wenas-seo' ),
			'yoast' => __( 'Yoast SEO', 'manny-wenas-seo' ),
			'rank'  => __( 'Rank Math', 'manny-wenas-seo' ),
		);
		return isset( $labels[ $source ] ) ? $labels[ $source ] : '';
	}

	/**
	 * URL of this page for a cleaned request.
	 *
	 * @param array $args  Cleaned request.
	 * @param array $extra Values to override.
	 * @return string
	 */
	private static function url( array $args, array $extra = array() ) {
		$args  = array_merge( $args, $extra );
		$query = array( 'page' => self::PAGE );
		if ( '' !== $args['post_type'] ) {
			$query['post_type'] = $args['post_type'];
		}
		if ( 'publish' !== $args['post_status'] ) {
			$query['post_status'] = $args['post_status'];
		}
		if ( '' !== $args['s'] ) {
			$query['s'] = $args['s'];
		}
		if ( $args['missing'] ) {
			$query['missing'] = $args['missing'];
		}
		if ( ! empty( $args['checks'] ) ) {
			$query['check'] = $args['checks'];
		}
		if ( self::PER_PAGE !== $args['per_page'] ) {
			$query['per_page'] = $args['per_page'];
		}
		foreach ( array( 'date_from', 'date_to' ) as $key ) {
			if ( '' !== $args[ $key ] ) {
				$query[ $key ] = $args[ $key ];
			}
		}
		if ( $args['paged'] > 1 ) {
			$query['paged'] = $args['paged'];
		}
		// add_query_arg() does not encode array values, so a search for "ATP & WTA #1" would split the link.
		return admin_url( 'admin.php' ) . '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * Render the page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'manny-wenas-seo' ), '', array( 'response' => 403 ) );
		}
		// Read-only filters in the URL, no state is changed: a nonce would only make the view impossible to bookmark.
		$args   = self::parse_request( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$result = self::query( $args );
		$pages  = max( 1, (int) ceil( $result['total'] / $args['per_page'] ) );
		$args['paged'] = $result['paged'];
		$ids = wp_list_pluck( $result['rows'], 'ID' );
		if ( $ids ) {
			// One query fills the post cache (edit links, titles, status) and one the meta cache, instead of a lookup per row.
			// Another plugin's pre_get_posts can still narrow this query; the rows it misses are then loaded one by one, which is slower but not wrong.
			get_posts(
				array(
					'include'                => $ids,
					'post_type'              => array_values( array_unique( wp_list_pluck( $result['rows'], 'post_type' ) ) ), // Not 'any': that skips types excluded from search.
					'post_status'            => 'any',
					'orderby'                => 'none',
					'numberposts'            => count( $ids ),
					'no_found_rows'          => true,
					'update_post_meta_cache' => true,
					'update_post_term_cache' => false,
					'suppress_filters'       => true,
				)
			);
		}

		MWSEO_Admin::shell_open(
			'overview',
			__( 'SEO Overview', 'manny-wenas-seo' ),
			__( 'See which posts have an SEO title, meta description and focus keyphrase. Nothing here is scored or changed.', 'manny-wenas-seo' )
		);
		self::render_filters( $args );
		?>
		<p class="mwseo-overview__note">
			<?php
			esc_html_e( 'The filters use what is stored. The cells show what the plugin reads for each post: a value stored by Manny Wenas SEO, Yoast SEO or Rank Math (with its source), or a value other code changes while it is read, for example through a metadata filter. Where Manny Wenas SEO prints the tags, a post without an SEO title uses the title template with the post title, and a post without a meta description uses its excerpt or the first 28 words (password-protected posts get none). When Yoast SEO or Rank Math is active it prints the tags instead.', 'manny-wenas-seo' );
			?>
		</p>
		<?php self::render_date_notice( $args ); ?>
		<p class="mwseo-overview__count">
			<?php
			/* translators: %s: number of posts. */
			echo esc_html( sprintf( _n( '%s post', '%s posts', $result['total'], 'manny-wenas-seo' ), number_format_i18n( $result['total'] ) ) );
			?>
		</p>
		<?php
		self::render_table( $result['rows'] );
		self::render_pages( $args, $pages );
		?>
		<p class="mwseo-overview__return">
			<a href="<?php echo esc_url( self::url( $args ) ); ?>"><?php esc_html_e( 'Link to this view', 'manny-wenas-seo' ); ?></a>
		</p>
		<?php
		MWSEO_Admin::shell_close();
	}

	/**
	 * Page links, built from the cleaned request only. paginate_links() is not used: it always copies the
	 * current URL's query into every link, so a value that parse_request() rejected (a bad date) came back.
	 * Same markup and spacing as paginate_links(): first and last page, two either side of the current one.
	 *
	 * @param array $args  Cleaned request.
	 * @param int   $pages Number of pages.
	 */
	private static function render_pages( array $args, $pages ) {
		if ( $pages < 2 ) {
			return;
		}
		$current = $args['paged'];
		$link    = static function ( $page, $text, $class = '' ) use ( $args ) {
			return '<a class="page-numbers' . ( $class ? ' ' . $class : '' ) . '" href="' . esc_url( self::url( $args, array( 'paged' => $page ) ) ) . '">' . $text . '</a>';
		};
		$out = array();
		if ( $current > 1 ) {
			$out[] = $link( $current - 1, esc_html__( '« Previous', 'manny-wenas-seo' ), 'prev' );
		}
		$gap = false;
		for ( $n = 1; $n <= $pages; $n++ ) {
			if ( $n === $current ) {
				$out[] = '<span aria-current="page" class="page-numbers current">' . esc_html( number_format_i18n( $n ) ) . '</span>';
				$gap   = false;
			} elseif ( 1 === $n || $pages === $n || abs( $n - $current ) <= 2 ) {
				$out[] = $link( $n, esc_html( number_format_i18n( $n ) ) );
				$gap   = false;
			} elseif ( ! $gap ) {
				$out[] = '<span class="page-numbers dots">&hellip;</span>';
				$gap   = true;
			}
		}
		if ( $current < $pages ) {
			$out[] = $link( $current + 1, esc_html__( 'Next »', 'manny-wenas-seo' ), 'next' );
		}
		// Every piece above is escaped as it is built.
		echo '<nav class="mwseo-overview__pages" aria-label="' . esc_attr__( 'Pages', 'manny-wenas-seo' ) . '">' . implode( "\n", $out ) . '</nav>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * One line about the date filter: active (the list is filtered on publication date but still sorted by
	 * last modified), or ignored and why.
	 *
	 * @param array $args Cleaned request.
	 */
	private static function render_date_notice( array $args ) {
		if ( 'invalid' === $args['date_notice'] ) {
			$text = __( 'The date filter was not applied: enter dates as YYYY-MM-DD.', 'manny-wenas-seo' );
		} elseif ( 'reversed' === $args['date_notice'] ) {
			$text = __( 'The date filter was not applied: the start date is after the end date.', 'manny-wenas-seo' );
		} elseif ( '' !== $args['date_from'] || '' !== $args['date_to'] ) {
			$text = __( 'Filtered by publication date, sorted by last modified.', 'manny-wenas-seo' );
		} else {
			return;
		}
		echo '<p class="mwseo-overview__date-note">' . esc_html( $text ) . '</p>';
	}

	/**
	 * The filter form (GET, so a filtered view has its own URL).
	 *
	 * @param array $args Cleaned request.
	 */
	private static function render_filters( array $args ) {
		$missing_labels = array(
			'title' => __( 'No SEO title set', 'manny-wenas-seo' ),
			'desc'  => __( 'No description set', 'manny-wenas-seo' ),
			'focus' => __( 'No keyphrase set', 'manny-wenas-seo' ),
		);
		$check_labels = array(
			'variables'    => __( 'A template variable is left in the text', 'manny-wenas-seo' ),
			/* translators: %d: number of characters. */
			'title_length' => sprintf( __( 'SEO title may be cut off in search results (over %d characters)', 'manny-wenas-seo' ), self::TITLE_MAX ),
			/* translators: %d: number of characters. */
			'desc_length'  => sprintf( __( 'Description may be cut off in search results (over %d characters)', 'manny-wenas-seo' ), self::DESC_MAX ),
			/* translators: %d: number of characters. */
			'title_short'  => sprintf( __( 'SEO title is very short (under %d characters)', 'manny-wenas-seo' ), self::TITLE_SHORT ),
			/* translators: %d: number of characters. */
			'desc_short'   => sprintf( __( 'Description is very short (under %d characters)', 'manny-wenas-seo' ), self::DESC_SHORT ),
		);
		?>
		<form method="get" class="mwseo-card mwseo-overview__filters">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
			<p>
				<label for="mwseo-ov-type"><?php esc_html_e( 'Post type', 'manny-wenas-seo' ); ?></label>
				<select id="mwseo-ov-type" name="post_type">
					<option value=""><?php esc_html_e( 'All', 'manny-wenas-seo' ); ?></option>
					<?php foreach ( self::post_types() as $type ) : ?>
						<?php $object = get_post_type_object( $type ); ?>
						<option value="<?php echo esc_attr( $type ); ?>" <?php selected( $args['post_type'], $type ); ?>><?php echo esc_html( $object ? $object->labels->name : $type ); ?></option>
					<?php endforeach; ?>
				</select>
				<label for="mwseo-ov-status"><?php esc_html_e( 'Status', 'manny-wenas-seo' ); ?></label>
				<select id="mwseo-ov-status" name="post_status">
					<option value="any" <?php selected( $args['post_status'], 'any' ); ?>><?php esc_html_e( 'All', 'manny-wenas-seo' ); ?></option>
					<?php foreach ( self::statuses() as $slug => $label ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $args['post_status'], $slug ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<label for="mwseo-ov-per"><?php esc_html_e( 'Per page', 'manny-wenas-seo' ); ?></label>
				<select id="mwseo-ov-per" name="per_page">
					<?php foreach ( array( 25, 50, 100 ) as $n ) : ?>
						<option value="<?php echo esc_attr( $n ); ?>" <?php selected( $args['per_page'], $n ); ?>><?php echo esc_html( $n ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<fieldset>
				<legend><?php esc_html_e( 'Show only posts where', 'manny-wenas-seo' ); ?></legend>
				<?php foreach ( $missing_labels as $field => $label ) : ?>
					<label class="mwseo-overview__check">
						<input type="checkbox" name="missing[]" value="<?php echo esc_attr( $field ); ?>" <?php checked( in_array( $field, $args['missing'], true ) ); ?>>
						<?php echo esc_html( $label ); ?>
					</label>
				<?php endforeach; ?>
				<span class="description"><?php esc_html_e( 'Several choices must all apply.', 'manny-wenas-seo' ); ?></span>
			</fieldset>
			<fieldset>
				<legend><?php esc_html_e( 'Look at stored SEO titles and descriptions', 'manny-wenas-seo' ); ?></legend>
				<?php foreach ( $check_labels as $check => $label ) : ?>
					<label class="mwseo-overview__check">
						<input type="checkbox" name="check[]" value="<?php echo esc_attr( $check ); ?>" <?php checked( in_array( $check, $args['checks'], true ) ); ?>>
						<?php echo esc_html( $label ); ?>
					</label>
				<?php endforeach; ?>
				<span class="description"><?php esc_html_e( 'Only values stored by Manny Wenas SEO are looked at. Search results are cut by width, not by characters, so the lengths are a guide. A field that is not set is found with the filters above.', 'manny-wenas-seo' ); ?></span>
			</fieldset>
			<fieldset class="mwseo-overview__dates">
				<legend><?php esc_html_e( 'Publication date', 'manny-wenas-seo' ); ?></legend>
				<label for="mwseo-ov-from"><?php esc_html_e( 'From', 'manny-wenas-seo' ); ?></label>
				<input type="date" id="mwseo-ov-from" name="date_from" value="<?php echo esc_attr( $args['date_from'] ); ?>">
				<label for="mwseo-ov-to"><?php esc_html_e( 'To', 'manny-wenas-seo' ); ?></label>
				<input type="date" id="mwseo-ov-to" name="date_to" value="<?php echo esc_attr( $args['date_to'] ); ?>">
				<span class="description"><?php esc_html_e( 'Both days included, in the site’s time zone. Either may be left empty.', 'manny-wenas-seo' ); ?></span>
			</fieldset>
			<p>
				<label for="mwseo-ov-s"><?php esc_html_e( 'Search', 'manny-wenas-seo' ); ?></label>
				<input type="search" id="mwseo-ov-s" name="s" value="<?php echo esc_attr( $args['s'] ); ?>" class="regular-text">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Apply', 'manny-wenas-seo' ); ?></button>
				<span class="description"><?php esc_html_e( 'Searches post titles and post IDs only, not the content or the SEO fields.', 'manny-wenas-seo' ); ?></span>
			</p>
		</form>
		<?php
	}

	/**
	 * The list itself.
	 *
	 * @param object[] $rows Posts of the current page.
	 */
	private static function render_table( array $rows ) {
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No posts match this view.', 'manny-wenas-seo' ) . '</p>';
			return;
		}
		?>
		<table class="widefat striped mwseo-overview__table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Post', 'manny-wenas-seo' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'manny-wenas-seo' ); ?></th>
					<th scope="col"><?php esc_html_e( 'SEO title', 'manny-wenas-seo' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Meta description', 'manny-wenas-seo' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Keyphrase', 'manny-wenas-seo' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Modified', 'manny-wenas-seo' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<?php
					$id     = (int) $row->ID;
					$status = get_post_status_object( $row->post_status );
					$link   = get_edit_post_link( $id );
					$title  = '' !== trim( $row->post_title ) ? $row->post_title : __( '(no title)', 'manny-wenas-seo' );
					?>
					<tr>
						<td>
							<?php if ( $link ) : ?>
								<a href="<?php echo esc_url( $link ); ?>"><strong><?php echo esc_html( $title ); ?></strong></a>
							<?php else : ?>
								<strong><?php echo esc_html( $title ); ?></strong>
							<?php endif; ?>
							<span class="mwseo-overview__id">
								<?php
								/* translators: %d: post ID. */
								echo esc_html( sprintf( __( 'ID %d', 'manny-wenas-seo' ), $id ) );
								?>
							</span>
						</td>
						<td><?php echo esc_html( $status ? $status->label : $row->post_status ); ?></td>
						<td><?php self::render_value( $id, 'title' ); ?></td>
						<td><?php self::render_value( $id, 'desc' ); ?></td>
						<td><?php self::render_value( $id, 'focus' ); ?></td>
						<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), $row->post_modified ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * One cell: the effective value and where it comes from, or "Not set".
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Field key.
	 */
	private static function render_value( $post_id, $key ) {
		$value = MWSEO_Meta::get( $post_id, $key );
		if ( '' === $value ) {
			echo '<span class="mwseo-overview__empty">' . esc_html__( 'Not set', 'manny-wenas-seo' ) . '</span>';
			return;
		}
		$source = self::source_label( self::source( $post_id, $key ) );
		if ( 'desc' === $key && mb_strlen( $value ) > 110 ) {
			echo '<details><summary>' . esc_html( mb_substr( $value, 0, 110 ) ) . '&hellip;</summary>' . esc_html( $value ) . '</details>';
		} else {
			echo esc_html( $value );
		}
		if ( '' !== $source ) {
			echo ' <span class="mwseo-overview__source">' . esc_html( $source ) . '</span>';
		}
	}
}
