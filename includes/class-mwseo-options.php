<?php
defined( 'ABSPATH' ) || exit;
/**
 * Plugin options accessor.
 *
 * @package MannyWenasSEO
 */

/**
 * Single-array options store.
 */
class MWSEO_Options {

	const KEY = 'mwseo_options';

	/**
	 * Option holding the revision of the defaults an install was set up with.
	 * Revision 2: optional output (extra sitemaps, HTML sitemap, llms.txt) is off
	 * until the site owner turns it on.
	 */
	const DEFAULTS_REV_KEY = 'mwseo_defaults_rev';
	const DEFAULTS_REV     = 2;

	/**
	 * Optional output that used to be on by default.
	 */
	const OPTIONAL_OUTPUT = array(
		'sitemap_news',
		'sitemap_images',
		'sitemap_videos',
		'sitemap_categories',
		'sitemap_tags',
		'sitemap_authors',
		'sitemap_html',
		'llms_enabled',
	);

	/**
	 * Request-level cache.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'title_template'        => '%%title%% %%sep%% %%sitename%%',
			'title_separator'       => '-',
			'post_types'            => array( 'post', 'page' ),
			'site_represents'       => 'organization',
			'org_name'              => get_bloginfo( 'name' ),
			'org_logo'              => 0,
			'person_user'           => 0,
			'social_profiles'       => '',
			'default_image'         => 0,
			'twitter_site'          => '',
			'fb_app_id'             => '',
			'article_type'          => 'Article',
			'sitemap_news'          => 0,
			'sitemap_images'        => 0,
			'sitemap_videos'        => 0,
			'sitemap_categories'    => 0,
			'sitemap_tags'          => 0,
			'sitemap_authors'       => 0,
			'sitemap_html'          => 0,
			'news_publication'      => get_bloginfo( 'name' ),
			'robots_custom'         => '',
			'robots_add_sitemap'    => 1,
			'llms_enabled'          => 0,
			'llms_intro'            => '',
			'gsc_client_id'         => '',
			'gsc_client_secret'     => '',
			'gsc_property'          => '',
			'indexnow_key'          => '',
			'gsc_html_filename'     => '',
			'bing_verification_key' => '',
			'trends_enabled'        => 0,
			'indexnow_enabled'      => 0,
		);
	}

	/**
	 * All options merged over defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::KEY, array() );
			self::$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		}
		return self::$cache;
	}

	/**
	 * Get one option.
	 *
	 * @param string $key     Option key.
	 * @param mixed  $fallback Fallback when the key is unknown.
	 * @return mixed
	 */
	public static function get( $key, $fallback = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Keep an existing site as it was when the defaults changed (revision 2).
	 *
	 * The optional output used to be on by default, so a site that never saved a value for it was
	 * running with it on. That value is written down once; only new installs start with it off.
	 * Does nothing when the revision is already recorded.
	 */
	public static function migrate_defaults() {
		if ( (int) get_option( self::DEFAULTS_REV_KEY, 0 ) >= self::DEFAULTS_REV ) {
			return;
		}
		$saved = get_option( self::KEY, array() );
		$saved = is_array( $saved ) ? $saved : array();
		foreach ( self::OPTIONAL_OUTPUT as $key ) {
			if ( ! array_key_exists( $key, $saved ) ) {
				$saved[ $key ] = 1;
			}
		}
		// update_option() also returns false for "nothing changed", so the stored row is read back.
		update_option( self::KEY, $saved, false );
		$stored = get_option( self::KEY, array() );
		$stored = is_array( $stored ) ? $stored : array();
		foreach ( self::OPTIONAL_OUTPUT as $key ) {
			if ( ! array_key_exists( $key, $stored ) ) {
				// The write did not stick: leave the revision unset, so the next request tries again.
				self::flush();
				return;
			}
		}
		update_option( self::DEFAULTS_REV_KEY, self::DEFAULTS_REV, false );
		self::flush();
	}

	/**
	 * A site was added to a network that has the plugin active for all sites.
	 *
	 * Such a site never runs activation, and with no stored row it looks like an old site that never
	 * saved a setting, so migrate_defaults() would keep the old defaults (optional output on) for it.
	 * It is a new site: give it the current defaults and the current revision.
	 *
	 * @param WP_Site $site New site.
	 */
	public static function new_site( $site ) {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! is_multisite() || ! $site || ! is_plugin_active_for_network( plugin_basename( MWSEO_FILE ) ) ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		try {
			if ( false === get_option( self::KEY ) ) {
				add_option( self::KEY, self::defaults(), '', false );
			}
			if ( (int) get_option( self::DEFAULTS_REV_KEY, 0 ) < self::DEFAULTS_REV ) {
				update_option( self::DEFAULTS_REV_KEY, self::DEFAULTS_REV, false );
			}
		} finally {
			restore_current_blog();
		}
		self::flush();
	}

	/**
	 * Persist options and reset the cache.
	 *
	 * @param array $values Full options array.
	 */
	public static function save( array $values ) {
		update_option( self::KEY, $values, false );
		self::flush();
	}

	/**
	 * Reset the request-level cache.
	 */
	public static function flush() {
		self::$cache = null;
	}
}
