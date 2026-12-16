<?php
/**
 * CI wp-config.php. Copied into a throwaway WordPress by tests/ci/run-wordpress.sh.
 * One WordPress, several table prefixes: the tests guard on their own disposable prefix.
 */
define( 'DB_NAME', getenv( 'MWSEO_DB_NAME' ) ?: 'wordpress_test' );
define( 'DB_USER', getenv( 'MWSEO_DB_USER' ) ?: 'root' );
define( 'DB_PASSWORD', getenv( 'MWSEO_DB_PASSWORD' ) ?: '' );
define( 'DB_HOST', getenv( 'MWSEO_DB_HOST' ) ?: '127.0.0.1' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

define( 'WP_HOME', 'http://127.0.0.1:8080' );
define( 'WP_SITEURL', 'http://127.0.0.1:8080' );
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_DEBUG_LOG', getenv( 'MWSEO_DEBUG_LOG' ) ?: true );
define( 'DISABLE_WP_CRON', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
define( 'WP_ENVIRONMENT_TYPE', 'local' );

$auth_salt = 'manny-ci-not-secret';
foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ) as $mwseo_ci_key ) {
	define( $mwseo_ci_key, $auth_salt . '-' . $mwseo_ci_key );
}

$table_prefix = getenv( 'MWSEO_PREFIX' ) ?: 'solstice_';

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once ABSPATH . 'wp-settings.php';
