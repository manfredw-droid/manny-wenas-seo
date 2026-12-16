<?php
/**
 * Router for PHP's built-in web server in CI: static files as-is, everything else to WordPress.
 * php -S 127.0.0.1:8080 -t /path/to/wordpress tests/ci/router.php
 */
$mwseo_ci_path = (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
if ( '/' !== $mwseo_ci_path && is_file( $_SERVER['DOCUMENT_ROOT'] . $mwseo_ci_path ) ) {
	return false;
}
$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $_SERVER['DOCUMENT_ROOT'] . '/index.php';
require $_SERVER['DOCUMENT_ROOT'] . '/index.php';
