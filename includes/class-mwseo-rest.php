<?php
defined( 'ABSPATH' ) || exit;
/**
 * REST API routes used by the editor UI.
 *
 * @package MannyWenasSEO
 */

/**
 * Registers the mwseo/v1 namespace.
 */
class MWSEO_Rest {

	/** @var SplObjectStorage|null Saves already considered during this request. */
	private static $score_refreshes;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'score_hooks' ) );
	}

	/** Register final-save hooks for configured post types. */
	public static function score_hooks() {
		foreach ( MWSEO_Options::get( 'post_types', array( 'post', 'page' ) ) as $post_type ) {
			add_action( "rest_after_insert_{$post_type}", array( __CLASS__, 'refresh_score' ), 10, 3 );
		}
	}

	/**
	 * Refresh the snapshot after a successful ordinary core REST save.
	 * Explicit score operations take precedence, including null resets.
	 *
	 * @param WP_Post         $post     Saved post.
	 * @param WP_REST_Request $request  Dispatched request.
	 * @param bool            $creating Whether this is a creation.
	 */
	public static function refresh_score( $post, $request, $creating ) {
		$attributes = $request->get_attributes();
		$callback   = isset( $attributes['callback'] ) ? $attributes['callback'] : null;
		if ( ! is_array( $callback ) || ! isset( $callback[0], $callback[1] ) ||
			! is_object( $callback[0] ) || 'WP_REST_Posts_Controller' !== get_class( $callback[0] ) ||
			! in_array( $callback[1], array( 'create_item', 'update_item' ), true ) ||
			! in_array( $request->get_method(), array( 'POST', 'PUT', 'PATCH' ), true ) ||
			! in_array( $post->post_type, MWSEO_Options::get( 'post_types', array( 'post', 'page' ) ), true ) ||
			( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ||
			wp_is_post_autosave( $post->ID ) || wp_is_post_revision( $post->ID ) ||
			! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}

		// Inspect supplied parameters, not schema defaults on irrelevant updates.
		$supplied = array_merge( $request->get_query_params(), $request->get_body_params(), (array) $request->get_json_params() );
		$meta     = isset( $supplied['meta'] ) ? $request->get_param( 'meta' ) : array();
		$meta     = is_array( $meta ) ? $meta : array();
		if ( array_key_exists( '_mwseo_score', $meta ) ) {
			return;
		}
		if ( ! $creating &&
			! array_intersect( array( 'content', 'title', 'slug' ), array_keys( $supplied ) ) &&
			! array_intersect( array( '_mwseo_title', '_mwseo_desc', '_mwseo_focus', '_mwseo_related' ), array_keys( $meta ) ) ) {
			return;
		}

		if ( null === self::$score_refreshes ) {
			self::$score_refreshes = new SplObjectStorage();
		}
		$seen = self::$score_refreshes->contains( $request ) ? self::$score_refreshes[ $request ] : array();
		if ( isset( $seen[ $post->ID ] ) ) {
			return;
		}
		$seen[ $post->ID ] = true;
		self::$score_refreshes[ $request ] = $seen;

		try {
			$stored_post = get_post( $post->ID );
			if ( ! $stored_post ) {
				throw new RuntimeException( 'missing_post' );
			}
			$result = self::analyze_post( $stored_post );
			if ( ! is_array( $result ) || ! isset( $result['score'] ) || ! is_int( $result['score'] ) ||
				$result['score'] < 0 || $result['score'] > 100 ) {
				throw new RuntimeException( 'invalid_analysis' );
			}
			$score = $result['score'];
			if ( self::stored_score_matches( $post->ID, $score ) ) {
				return;
			}
			MWSEO_Meta::set( $post->ID, 'score', $score );
			if ( ! self::stored_score_matches( $post->ID, $score ) ) {
				throw new RuntimeException( 'score_write_failed' );
			}
		} catch ( Throwable $error ) {
			// Content is already saved. Do not invent a zero, undo the save or leak content.
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- deliberate: one line with the post ID only, so a failed score refresh is diagnosable.
			error_log( 'Manny Wenas SEO: REST score snapshot refresh failed for post ' . (int) $post->ID . '.' );
		}
	}

	/** Check actual storage, distinguishing a valid zero from a missing record. */
	private static function stored_score_matches( $post_id, $score ) {
		$stored = get_post_meta( $post_id, '_mwseo_score', true );
		return metadata_exists( 'post', $post_id, '_mwseo_score' ) && is_scalar( $stored ) && (string) $stored === (string) $score;
	}

	/**
	 * Routes.
	 */
	public static function routes() {
		$can_edit = static function ( WP_REST_Request $req ) {
			$id = (int) $req->get_param( 'post_id' );
			return $id ? current_user_can( 'edit_post', $id ) : current_user_can( 'edit_posts' );
		};

		register_rest_route(
			'mwseo/v1',
			'/analyze',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_analyze' ),
				'permission_callback' => $can_edit,
			)
		);
		register_rest_route(
			'mwseo/v1',
			'/gsc/(?P<post_id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_gsc' ),
				'permission_callback' => $can_edit,
			)
		);  }

	/**
	 * POST /analyze: live analysis of unsaved editor state.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return array
	 */
	public static function rest_analyze( WP_REST_Request $req ) {
		$related = array_map( 'sanitize_text_field', (array) $req->get_param( 'related' ) );
		$result  = MWSEO_Analyzer::analyze(
			array(
				'title'    => sanitize_text_field( (string) $req->get_param( 'title' ) ),
				'desc'     => sanitize_textarea_field( (string) $req->get_param( 'desc' ) ),
				'slug'     => sanitize_title( (string) $req->get_param( 'slug' ) ),
				'focus'    => sanitize_text_field( (string) $req->get_param( 'focus' ) ),
				'related'  => $related,
				'content'  => wp_kses_post( (string) $req->get_param( 'content' ) ),
				'featured' => self::featured_image( (int) $req->get_param( 'featured_media' ) ),
			)
		);
		// The editor's snippet preview: computed by the same code that prints the tags, from the unsaved
		// values, in the same request as the score (so it changes after the same pause in typing).
		$preview = $req->get_param( 'preview' );
		$post_id = (int) $req->get_param( 'post_id' );
		if ( is_array( $result ) && is_array( $preview ) && $post_id && ! MWSEO_Compat::owns_title_fields() ) {
			$edits = array(
				'post_content' => wp_kses_post( (string) $req->get_param( 'content' ) ),
				'post_name'    => sanitize_title( (string) $req->get_param( 'slug' ) ),
				'meta'         => array(),
			);
			foreach ( array( 'post_title', 'post_excerpt' ) as $field ) {
				if ( isset( $preview[ $field ] ) && is_string( $preview[ $field ] ) ) {
					$edits[ $field ] = wp_kses_post( $preview[ $field ] );
				}
			}
			// The editor only says whether the post has a password; the frontend only needs to know that.
			if ( isset( $preview['protected'] ) ) {
				$edits['post_password'] = rest_sanitize_boolean( $preview['protected'] ) ? 'protected' : '';
			}
			foreach ( array( 'title' => 'sanitize_text_field', 'desc' => 'sanitize_textarea_field' ) as $key => $clean ) {
				if ( isset( $preview['meta'][ $key ] ) && is_string( $preview['meta'][ $key ] ) ) {
					$edits['meta'][ $key ] = $clean( $preview['meta'][ $key ] );
				}
			}
			$result['preview'] = MWSEO_Head::preview( $post_id, $edits );
		}
		return $result;
	}

	/**
	 * Analyse a stored post.
	 *
	 * @param WP_Post $post Post.
	 * @return array
	 */
	public static function analyze_post( $post ) {
		$id = $post->ID;

		// Blocks that list other posts would otherwise count their titles, excerpts and
		// links as this post's own text, which the editor's live analysis never sees.
		add_filter( 'pre_render_block', array( __CLASS__, 'skip_listing_block' ), 10, 2 );
		try {
			$content = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		} finally {
			remove_filter( 'pre_render_block', array( __CLASS__, 'skip_listing_block' ), 10 );
		}

		return MWSEO_Analyzer::analyze(
			array(
				'title'    => MWSEO_Meta::get( $id, 'title' ),
				'desc'     => MWSEO_Meta::get( $id, 'desc' ),
				'slug'     => $post->post_name,
				'focus'    => MWSEO_Meta::get( $id, 'focus' ),
				'related'  => MWSEO_Meta::get( $id, 'related' ),
				'content'  => $content,
				'featured' => self::featured_image( (int) get_post_thumbnail_id( $post ) ),
			)
		);
	}

	/**
	 * The featured image's alt text, for the analysis. Null without a usable image.
	 *
	 * @param int $attachment_id Attachment ID, 0 for none.
	 * @return array|null id, alt and src.
	 */
	private static function featured_image( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) ) {
			return null;
		}
		return array(
			'id'  => $attachment_id,
			'alt' => trim( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) ),
			'src' => (string) wp_get_attachment_url( $attachment_id ),
		);
	}

	/**
	 * During stored-post analysis only: render nothing for blocks that pull in other content.
	 *
	 * @param string|null $pre_render   Short-circuit value.
	 * @param array       $parsed_block Parsed block.
	 * @return string|null
	 */
	public static function skip_listing_block( $pre_render, $parsed_block ) {
		/**
		 * Filters the blocks left out of the stored SEO analysis because they show other posts' content.
		 *
		 * @param string[] $blocks Block names.
		 */
		$skip = (array) apply_filters(
			'mwseo_analysis_skipped_blocks',
			array(
				'mannywenas/featured-slider',
				'core/latest-posts',
				'core/latest-comments',
				'core/query',
				'core/rss',
				'core/archives',
				'core/categories',
				'core/tag-cloud',
				'core/calendar',
				'core/page-list',
				'core/navigation',
				'core/template-part',
			)
		);
		if ( isset( $parsed_block['blockName'] ) && in_array( $parsed_block['blockName'], $skip, true ) ) {
			return '';
		}
		return $pre_render;
	}

	/**
	 * GET /gsc/<id>: per-post query data.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return array|WP_Error
	 */
	public static function rest_gsc( WP_REST_Request $req ) {
		$post_id = (int) $req['post_id'];
		$rows    = MWSEO_Gsc::page_queries( get_permalink( $post_id ) );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		return array( 'rows' => $rows );
	}
}
