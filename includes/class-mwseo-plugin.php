<?php
defined( 'ABSPATH' ) || exit;
/**
 * Plugin bootstrap.
 *
 * @package MannyWenasSEO
 */

/**
 * Wires all modules together and handles activation/deactivation.
 */
final class MWSEO_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var MWSEO_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the singleton.
	 *
	 * @return MWSEO_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Boot modules.
	 */
	private function __construct() {
		MWSEO_Options::migrate_defaults();
		add_action( 'wp_initialize_site', array( 'MWSEO_Options', 'new_site' ), 900 );
		MWSEO_Meta::init();
		MWSEO_Metabox::init();
		MWSEO_Companion::init();
		MWSEO_Admin::init();
		MWSEO_Settings::init();
		MWSEO_Setup::init();
		MWSEO_Rest::init();
		MWSEO_Head::init();
		MWSEO_Schema::init();
		MWSEO_Yoast::init();
		MWSEO_Compat::init();
		MWSEO_Sitemaps::init();
		MWSEO_Robots_Txt::init();
		MWSEO_Notices::init();
		MWSEO_Verification::init();
		MWSEO_Indexnow::init();
		MWSEO_Llms_Txt::init();
		MWSEO_Gsc::init();
		MWSEO_Abilities::init();
		MWSEO_Importer::init();
		if ( is_admin() ) {
			MWSEO_Overview::init();
		}
		MWSEO_Trends::init();
	}

	/**
	 * Activation: defaults, rewrite rules and cron.
	 *
	 * @param bool $network_wide Whether the plugin is activated for a whole network (Multisite).
	 */
	public static function activate( $network_wide = false ) {
		$is_new_install = ( false === get_option( MWSEO_Options::KEY ) );
		if ( $is_new_install ) {
			add_option( MWSEO_Options::KEY, MWSEO_Options::defaults(), '', false );
		}
		// A new install keeps the defaults it was just given; a site that was already set up
		// before the optional output went off by default keeps what it was running.
		MWSEO_Options::migrate_defaults();
		// Only a first-time installation lands on the setup screen; existing sites are never redirected.
		MWSEO_Setup::flag_new_install( $is_new_install );
		MWSEO_Options::flush();
		// Content may have changed while the plugin was not running; also covers a plugin that
		// was removed or disabled without being deactivated.
		MWSEO_Media_Index::reset( (bool) $network_wide );
		MWSEO_Indexnow::ensure_key();
		MWSEO_Sitemaps::add_rewrites();
		MWSEO_Llms_Txt::add_rewrites();
		flush_rewrite_rules();
		if ( ! wp_next_scheduled( 'mwseo_weekly' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', 'mwseo_weekly' );
		}
		MWSEO_Llms_Txt::regenerate();
	}

	/**
	 * Deactivation: clear cron and rewrite rules.
	 *
	 * @param bool $network_wide Whether the plugin is deactivated for a whole network (Multisite).
	 */
	public static function deactivate( $network_wide = false ) {
		wp_clear_scheduled_hook( 'mwseo_weekly' );
		// From here on nothing records which posts have media: stop the scheduled catch-up and
		// make the next activation read the content again.
		MWSEO_Media_Index::reset( (bool) $network_wide );
		flush_rewrite_rules();
	}
}
