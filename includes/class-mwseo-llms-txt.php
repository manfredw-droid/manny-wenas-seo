<?php
defined( 'ABSPATH' ) || exit;
/**
 * Generates the llms.txt output.
 *
 * @package MannyWenasSEO
 */

/**
 * Serves /llms.txt (cached for ten minutes at most, cleared on save) and maintains weekly snapshots. Cornerstone content is listed first.
 */
class MWSEO_Llms_Txt {

	const OPTION = 'mwseo_llms_txt';

	/**
	 * Transient holding the last successfully built body, so a crawler hitting
	 * /llms.txt repeatedly does not trigger a full rebuild every time.
	 */
	const CACHE = 'mwseo_llms_cache';

	/**
	 * Generation of the cache; changed by every flush().
	 */
	const GEN = 'mwseo_llms_gen';

	/**
	 * Longest a served body can lag behind the site. Saving a post or the
	 * settings clears it sooner.
	 */
	const CACHE_TTL = 600;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrites' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'serve' ), 0 );
		add_action( 'mwseo_weekly', array( __CLASS__, 'regenerate' ) );
		// Any saved setting can change what is listed (post types, intro, site name use): rebuild on the next request.
		add_action( 'update_option_' . MWSEO_Options::KEY, array( __CLASS__, 'flush' ) );
	}

	/**
	 * Rewrite rule.
	 */
	public static function add_rewrites() {
		add_rewrite_rule( '^llms\.txt$', 'index.php?mwseo_llms=1', 'top' );
	}

	/**
	 * Query vars.
	 *
	 * @param array $vars Vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = 'mwseo_llms';
		return $vars;
	}

	/**
	 * Serve the file.
	 */
	public static function serve() {
		if ( ! get_query_var( 'mwseo_llms' ) ) {
			return;
		}
		nocache_headers();
		// WordPress before 6.8 does not always include no-store for anonymous visitors.
		header( 'Cache-Control: no-store, private, no-cache, must-revalidate, max-age=0' );
		if ( ! MWSEO_Options::get( 'llms_enabled' ) || ! get_option( 'blog_public' ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return;
		}
		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex' );
		// A body is served from the short cache or built completely before emitting anything.
		// A failed build is never stored and never replaced by the weekly snapshot.
		// The cache holds the generation it was built in. flush() starts a new generation, so a build that
		// was already running when something changed (a post made private, say) can still write its result
		// afterwards, but it is never served: its generation is no longer the current one.
		$gen   = (string) get_option( self::GEN, '0' );
		$cache = get_transient( self::CACHE );
		if ( is_array( $cache ) && isset( $cache['gen'], $cache['body'] ) && $gen === $cache['gen'] && is_string( $cache['body'] ) && '' !== $cache['body'] ) {
			echo $cache['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text.
			exit;
		}
		$level = ob_get_level();
		ob_start();
		try {
			$body = self::build();
			if ( ! is_string( $body ) ) {
				throw new \UnexpectedValueException( 'Invalid llms.txt output.' );
			}
		} catch ( \Throwable $e ) {
			$body = null;
		} finally {
			// Discard incidental output from generation/filter callbacks, including failures.
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
		}
		if ( null === $body ) {
			status_header( 503 );
			echo 'llms.txt is temporarily unavailable.';
			exit;
		}
		set_transient(
			self::CACHE,
			array(
				'gen'  => $gen,
				'body' => $body,
			),
			self::CACHE_TTL
		);
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text.
		exit;
	}

	/**
	 * Drop the short cache so the next request builds a fresh body.
	 */
	public static function flush() {
		update_option( self::GEN, uniqid( '', true ), true );
		delete_transient( self::CACHE );
	}

	/**
	 * Rebuild the compatibility snapshot (weekly cron and on settings save).
	 * Public serving never uses this snapshot as its authority or fallback.
	 */
	public static function regenerate() {
		self::flush();
		// llms.txt is optional output. While it is off nothing is built, and a snapshot left from an
		// earlier time it was on is removed.
		if ( ! MWSEO_Options::get( 'llms_enabled' ) ) {
			delete_option( self::OPTION );
			return;
		}
		update_option( self::OPTION, self::build(), false );
	}

	/**
	 * Build the llms.txt body.
	 *
	 * @return string
	 */
	public static function build() {
		$lines   = array();
		$lines[] = '# ' . wp_strip_all_tags( get_bloginfo( 'name' ) );
		$intro   = trim( (string) MWSEO_Options::get( 'llms_intro' ) );
		if ( ! $intro ) {
			$intro = get_bloginfo( 'description' );
		}
		if ( $intro ) {
			$lines[] = '';
			$lines[] = '> ' . preg_replace( '/\s+/', ' ', wp_strip_all_tags( $intro ) );
		}

		$types = MWSEO_Options::get( 'post_types' );
		$seen  = array();

		// noindex is excluded in SQL (see exclude_noindex_sql) so it happens before the limit of 50.
		// Only the call that registers the filter removes it, so a nested build() cannot strip an outer one.
		$added = false === has_filter( 'get_meta_sql', array( __CLASS__, 'exclude_noindex_sql' ) );
		if ( $added ) {
			add_filter( 'get_meta_sql', array( __CLASS__, 'exclude_noindex_sql' ), 10, 6 );
		}
		try {
			$cornerstone = get_posts(
				array(
					'post_type'                   => $types,
					'post_status'                 => 'publish',
					'posts_per_page'              => 50,
					'has_password'                => false,
					'orderby'                     => 'modified',
					'mwseo_llms_cornerstone'      => 1,
					// The same definition as the Cornerstone column and filter (an explicit opt-out wins over an old SEO
					// plugin flag), applied as key-bounded subqueries. The meta query is only the cheap single-join prefilter.
					'mwseo_effective_cornerstone' => 1,
					'meta_query'                  => MWSEO_Meta::cornerstone_candidate_meta_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				)
			);
		} finally {
			if ( $added ) {
				remove_filter( 'get_meta_sql', array( __CLASS__, 'exclude_noindex_sql' ), 10 );
			}
		}
		$entries = array();
		foreach ( $cornerstone as $p ) {
			$entry = self::entry( $p );
			if ( null !== $entry ) {
				$seen[]   = $p->ID;
				$entries[] = $entry;
			}
		}
		if ( $entries ) {
			$lines[] = '';
			$lines[] = '## ' . __( 'Key content', 'manny-wenas-seo' );
			$lines   = array_merge( $lines, $entries );
		}

		foreach ( $types as $type ) {
			$obj   = get_post_type_object( $type );
			$posts = get_posts(
				array(
					'post_type'      => $type,
					'post_status'    => 'publish',
					'posts_per_page' => 100,
					'has_password'   => false,
					'post__not_in'   => $seen ? $seen : array( 0 ),
					'mwseo_indexable_only' => 1,
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						'relation' => 'OR',
						array(
							'key'     => '_mwseo_noindex',
							'compare' => 'NOT EXISTS',
						),
						// Any row at all (a value test would drop rows whose value is NULL): the exact rule decides.
						array(
							'key'     => '_mwseo_noindex',
							'compare' => 'EXISTS',
						),
					),
				)
			);
			if ( ! $posts || ! $obj ) {
				continue;
			}
			$entries = array();
			foreach ( $posts as $p ) {
				$entry = self::entry( $p );
				if ( null !== $entry ) {
					$entries[] = $entry;
				}
			}
			if ( ! $entries ) {
				continue;
			}
			$lines[] = '';
			$lines[] = '## ' . $obj->labels->name;
			$lines   = array_merge( $lines, $entries );
		}

		return apply_filters( 'mwseo_llms_txt', implode( "\n", $lines ) . "\n", $lines );
	}

	/**
	 * Add the noindex exclusion to the cornerstone query only.
	 *
	 * Same rule as the ordinary selection and as the page itself: the exact noindex test
	 * of MWSEO_Meta::get() (first row of the key; '1', 'true' and 'on' count), as
	 * correlated subqueries limited to this key, so no second postmeta join multiplies
	 * the rows (a meta_query clause would add an unrestricted join).
	 *
	 * @param array  $sql                Meta SQL parts (join, where).
	 * @param array  $queries            Meta queries.
	 * @param string $type               Meta type.
	 * @param string $primary_table      Primary table.
	 * @param string $primary_id_column  Primary ID column.
	 * @param mixed  $context            The WP_Query being built.
	 * @return array
	 */
	public static function exclude_noindex_sql( $sql, $queries, $type, $primary_table, $primary_id_column, $context = null ) {
		if ( 'post' !== $type || ! $context instanceof WP_Query || ! $context->get( 'mwseo_llms_cornerstone' ) || ! is_array( $sql ) ) {
			return $sql;
		}
		$id           = esc_sql( $primary_table ) . '.' . esc_sql( $primary_id_column );
		$sql['where'] = ( isset( $sql['where'] ) ? $sql['where'] : '' ) . ' AND ' . MWSEO_Meta::indexable_where_sql( $id );
		return $sql;
	}

	/**
	 * One markdown list entry.
	 *
	 * @param WP_Post $p Post.
	 * @return string|null Null when the candidate is no longer publicly eligible.
	 */
	private static function entry( $p ) {
		$p = get_post( $p->ID );
		if ( ! $p || 'publish' !== $p->post_status || '' !== (string) $p->post_password || ! is_post_publicly_viewable( $p ) ) {
			return null;
		}
		$desc = MWSEO_Head::description_for_post( $p->ID );
		$line = '- [' . str_replace( array( '[', ']' ), '', wp_strip_all_tags( get_the_title( $p ) ) ) . '](' . get_permalink( $p ) . ')';
		return $desc ? $line . ': ' . preg_replace( '/\s+/', ' ', $desc ) : $line;
	}
}
