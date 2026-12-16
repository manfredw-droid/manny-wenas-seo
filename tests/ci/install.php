<?php
/**
 * CI helper: install WordPress for the table prefix in MWSEO_PREFIX, then activate Manny.
 *
 * Usage: MWSEO_PREFIX=solstice_ php tests/ci/install.php /path/to/wordpress
 *
 * Only for throwaway CI databases. The admin password is random and never printed.
 */
if ( 'cli' !== PHP_SAPI || empty( $argv[1] ) ) {
	fwrite( STDERR, "Usage: php tests/ci/install.php /path/to/wordpress\n" );
	exit( 2 );
}
$mwseo_ci_wp   = rtrim( $argv[1], '/' );
$mwseo_ci_step = isset( $argv[2] ) ? $argv[2] : 'install';

if ( 'install' === $mwseo_ci_step ) {
	define( 'WP_INSTALLING', true );
	require $mwseo_ci_wp . '/wp-load.php';
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	if ( ! is_blog_installed() ) {
		$mwseo_ci_result = wp_install( 'Manny CI', 'admin', 'admin@example.test', false, '', wp_generate_password( 32 ) );
		if ( empty( $mwseo_ci_result['user_id'] ) ) {
			fwrite( STDERR, "WordPress install failed for prefix {$wpdb->prefix}\n" );
			exit( 1 );
		}
	}
	// Pretty permalinks, as most live sites use them.
	update_option( 'permalink_structure', '/%postname%/' );
	echo "installed {$wpdb->prefix} (WordPress " . get_bloginfo( 'version' ) . ")\n";
	// Activation runs in a fresh process: WP_INSTALLING changes how plugins load.
	passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( $mwseo_ci_wp ) . ' activate', $mwseo_ci_code );
	exit( $mwseo_ci_code );
}

require $mwseo_ci_wp . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
wp_set_current_user( 1 );
$mwseo_ci_result = activate_plugin( 'manny-wenas-seo/manny-wenas-seo.php' );
if ( is_wp_error( $mwseo_ci_result ) ) {
	fwrite( STDERR, 'Activation failed: ' . $mwseo_ci_result->get_error_message() . "\n" );
	exit( 1 );
}
flush_rewrite_rules( false );
echo 'activated Manny Wenas SEO ' . MWSEO_VERSION . "\n";
