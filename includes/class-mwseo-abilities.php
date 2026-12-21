<?php
defined( 'ABSPATH' ) || exit;
/**
 * WordPress Abilities API integration (WP 6.9+).
 *
 * @package MannyWenasSEO
 */

/**
 * Exposes SEO capabilities to AI agents under the "mwseo" namespace.
 */
class MWSEO_Abilities {

	/**
	 * Hooks. Silently inert on WordPress versions without the Abilities API.
	 */
	public static function init() {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'categories' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register the ability category.
	 */
	public static function categories() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			'mwseo',
			array(
				'label'       => __( 'SEO', 'manny-wenas-seo' ),
				'description' => __( 'Read and improve on-page SEO.', 'manny-wenas-seo' ),
			)
		);
	}

	/**
	 * Register abilities.
	 */
	public static function register() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		$post_id_schema = array(
			'type'       => 'object',
			'properties' => array(
				'post_id' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => __( 'Post or page ID.', 'manny-wenas-seo' ),
				),
			),
			'required'   => array( 'post_id' ),
		);

		// Always about one real post: ID 0 would make get_post() fall back to the global post, so the
		// right to edit would be checked on one post and the work done on another.
		$can_edit = static function ( $input = array() ) {
			$id = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;
			return $id > 0 && get_post( $id ) instanceof WP_Post && current_user_can( 'edit_post', $id );
		};

		wp_register_ability(
			'mwseo/get-seo-analysis',
			array(
				'label'               => __( 'Get SEO analysis', 'manny-wenas-seo' ),
				'description'         => __( 'Returns the 0-100 SEO and readability score, written verdict and per-check results for a post.', 'manny-wenas-seo' ),
				'category'            => 'mwseo',
				'input_schema'        => $post_id_schema,
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => $can_edit,
				'execute_callback'    => static function ( $input ) {
					$post = get_post( (int) $input['post_id'] );
					return $post ? MWSEO_Rest::analyze_post( $post ) : new WP_Error( 'mwseo_not_found', __( 'Post not found.', 'manny-wenas-seo' ) );
				},
				'meta'                => array(
					'show_in_rest' => true,
					'annotations'  => array( 'readonly' => true ),
				),
			)
		);

		wp_register_ability(
			'mwseo/get-seo-meta',
			array(
				'label'               => __( 'Get SEO meta', 'manny-wenas-seo' ),
				'description'         => __( 'Returns the focus keyphrase, related keyphrases, SEO title, meta description and robots flags for a post.', 'manny-wenas-seo' ),
				'category'            => 'mwseo',
				'input_schema'        => $post_id_schema,
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => $can_edit,
				'execute_callback'    => static function ( $input ) {
					$id = (int) $input['post_id'];
					return array(
						'focus'       => MWSEO_Meta::get( $id, 'focus' ),
						'related'     => MWSEO_Meta::get( $id, 'related' ),
						'title'       => MWSEO_Meta::get( $id, 'title' ),
						'desc'        => MWSEO_Meta::get( $id, 'desc' ),
						'noindex'     => MWSEO_Meta::get( $id, 'noindex' ),
						'nofollow'    => MWSEO_Meta::get( $id, 'nofollow' ),
						'cornerstone' => MWSEO_Meta::get( $id, 'cornerstone' ),
						'score'       => MWSEO_Meta::get( $id, 'score' ),
					);
				},
				'meta'                => array(
					'show_in_rest' => true,
					'annotations'  => array( 'readonly' => true ),
				),
			)
		);

		wp_register_ability(
			'mwseo/update-seo-meta',
			array(
				'label'               => __( 'Update SEO meta', 'manny-wenas-seo' ),
				'description'         => __( 'Sets the focus keyphrase, up to two related keyphrases, SEO title, meta description and robots flags for a post. Only supplied fields change.', 'manny-wenas-seo' ),
				'category'            => 'mwseo',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'  => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'focus'    => array( 'type' => 'string' ),
						'related'  => array(
							'type'     => 'array',
							'items'    => array( 'type' => 'string' ),
							'maxItems' => 2,
						),
						'title'    => array( 'type' => 'string' ),
						'desc'     => array( 'type' => 'string' ),
						'noindex'  => array( 'type' => 'boolean' ),
						'nofollow' => array( 'type' => 'boolean' ),
					),
					'required'             => array( 'post_id' ),
					// Reject fields this ability does not set (e.g. score) instead of silently ignoring them.
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => $can_edit,
				'execute_callback'    => static function ( $input ) {
					$post = get_post( (int) $input['post_id'] );
					if ( ! $post ) {
						return new WP_Error( 'mwseo_not_found', __( 'Post not found.', 'manny-wenas-seo' ) );
					}
					// What was asked for, as it must be stored. An empty value is a deliberate clear.
					$want = array();
					foreach ( array( 'focus', 'title' ) as $k ) {
						if ( isset( $input[ $k ] ) ) {
							$want[ $k ] = sanitize_text_field( $input[ $k ] );
						}
					}
					if ( isset( $input['desc'] ) ) {
						$want['desc'] = sanitize_textarea_field( $input['desc'] );
					}
					if ( isset( $input['related'] ) ) {
						$want['related'] = array_values( array_slice( array_filter( array_map( 'sanitize_text_field', (array) $input['related'] ) ), 0, 2 ) );
					}
					foreach ( array( 'noindex', 'nofollow' ) as $k ) {
						if ( isset( $input[ $k ] ) ) {
							$want[ $k ] = (bool) $input[ $k ];
						}
					}
					foreach ( $want as $k => $v ) {
						MWSEO_Meta::set_explicit( $post->ID, $k, $v );
					}
					// update_post_meta() also returns false for "nothing changed", so success is judged by reading the row back.
					foreach ( $want as $k => $v ) {
						$row = get_post_meta( $post->ID, '_mwseo_' . $k, true );
						if ( ! is_bool( $v ) && ( '' === $v || array() === $v ) ) {
							// A missing row also reads as empty, so the empty row itself has to be there.
							$ok = metadata_exists( 'post', $post->ID, '_mwseo_' . $k ) && ( '' === $row || array() === $row );
						} elseif ( is_bool( $v ) ) {
							$ok = $v === in_array( (string) $row, MWSEO_Meta::BOOLEAN_TRUE, true );
						} elseif ( is_array( $v ) ) {
							$ok = $v === ( is_array( $row ) ? array_values( $row ) : array() );
						} else {
							$ok = $v === (string) $row;
						}
						if ( ! $ok ) {
							return new WP_Error(
								'mwseo_write_failed',
								/* translators: %s: field name. */
								sprintf( __( 'Could not save the %s field.', 'manny-wenas-seo' ), $k )
							);
						}
					}
					$res = MWSEO_Rest::analyze_post( $post );
					MWSEO_Meta::set( $post->ID, 'score', (int) $res['score'] );
					return $res;
				},
				'meta'                => array( 'show_in_rest' => true ),
			)
		);

		wp_register_ability(
			'mwseo/list-low-scoring-posts',
			array(
				'label'               => __( 'List low-scoring posts', 'manny-wenas-seo' ),
				'description'         => __( 'Lists published posts and pages whose stored SEO score is below a threshold, lowest first. Scores are stored snapshots: they can be out of date after an import or a direct change to a post\'s metadata. A post without a focus keyphrase has its keyphrase checks marked not applicable, so its score is out of fewer points and not comparable with the others: see keyphrase_active, or set keyphrase_only.', 'manny-wenas-seo' ),
				'category'            => 'mwseo',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'threshold' => array(
							'type'    => 'integer',
							'default' => 60,
						),
						'limit'     => array(
							'type'    => 'integer',
							'default' => 20,
						),
						'keyphrase_only' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'Only list posts that have a focus keyphrase (saved in Manny Wenas SEO, or imported from Yoast SEO or Rank Math), so every score includes the keyphrase checks.',
						),
					),
				),
				'output_schema'       => array( 'type' => 'array' ),
				'permission_callback' => static function () {
					// Intentionally broad: editors (edit_others_posts) and administrators (manage_options) may list scores across all authors and post types.
					return current_user_can( 'edit_others_posts' ) || current_user_can( 'manage_options' );
				},
				'execute_callback'    => static function ( $input ) {
					$threshold = isset( $input['threshold'] ) ? (int) $input['threshold'] : 60;
					$limit     = isset( $input['limit'] ) ? min( 100, max( 1, (int) $input['limit'] ) ) : 20;
					$args      = array(
						'post_type'      => MWSEO_Options::get( 'post_types' ),
						'post_status'    => 'publish',
						'posts_per_page' => $limit,
						'meta_key'       => '_mwseo_score', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
						'meta_value'     => $threshold, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
						'meta_compare'   => '<',
						'meta_type'      => 'NUMERIC',
						// The ID breaks ties, so paging through equal scores never repeats or skips a post.
						'orderby'        => array(
							'meta_value_num' => 'ASC',
							'ID'             => 'ASC',
						),
						'order'          => 'ASC',
					);
					// The keyphrase that counts is the one the scorer uses (our own, else Yoast SEO or Rank Math,
					// and an explicit empty value stays empty): the same rule as the Overview, in SQL, so the
					// filter is applied before the limit.
					$only = ! empty( $input['keyphrase_only'] );
					$cond = static function ( $where ) {
						global $wpdb;
						return $where . ' AND ' . MWSEO_Overview::set_sql( 'focus', "{$wpdb->posts}.ID" );
					};
					if ( $only ) {
						add_filter( 'posts_where', $cond );
					}
					// The SQL is a prefilter. keyphrase_active (trimmed, as the scorer reads it) is the rule, so the
					// result is filled from successive batches until the limit is reached; the limit never cuts
					// off posts that qualify.
					$posts = array();
					try {
						if ( $only ) {
							$args['posts_per_page'] = 100;
							$args['no_found_rows']  = true;
							for ( $page = 1; count( $posts ) < $limit; $page++ ) {
								$args['paged'] = $page;
								$batch         = ( new WP_Query( $args ) )->posts;
								foreach ( $batch as $p ) {
									if ( '' !== trim( (string) MWSEO_Meta::get( $p->ID, 'focus' ) ) && count( $posts ) < $limit ) {
										$posts[] = $p;
									}
								}
								if ( count( $batch ) < 100 ) { // The last batch: every candidate has been looked at.
									break;
								}
							}
						} else {
							$posts = ( new WP_Query( $args ) )->posts;
						}
					} finally {
						if ( $only ) {
							remove_filter( 'posts_where', $cond );
						}
					}
					$out = array();
					foreach ( $posts as $p ) {
						$out[] = array(
							'post_id' => $p->ID,
							'title'   => get_the_title( $p ),
							'url'     => get_permalink( $p ),
							'score'   => MWSEO_Meta::get( $p->ID, 'score' ),
							// False: the keyphrase checks were not applicable, so the score is out of fewer points.
							'keyphrase_active' => '' !== trim( (string) MWSEO_Meta::get( $p->ID, 'focus' ) ),
						);
					}
					return $out;
				},
				'meta'                => array(
					'show_in_rest' => true,
					'annotations'  => array( 'readonly' => true ),
				),
			)
		);
	}
}
