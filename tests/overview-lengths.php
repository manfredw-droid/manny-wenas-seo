<?php
/**
 * 1.4.1 isolated regressions: the SEO Overview looks only at what search results may cut off.
 * php tests/overview-lengths.php [source-root]
 * Production MWSEO_Overview::check_sql() with a fake $wpdb that fills in the placeholders; no WordPress runtime.
 */
define( 'ABSPATH', __DIR__ . '/' );
function __( $t, $d = '' ) { return $t; }
$wpdb = new class() {
	public $postmeta = 'wp_postmeta';
	public $posts    = 'wp_posts';
	public function prepare( $sql, $args ) { return vsprintf( str_replace( '%s', "'%s'", $sql ), $args ); }
};
$GLOBALS['wpdb'] = $wpdb;
$root = $argv[1] ?? dirname( __DIR__ );
require $root . '/includes/class-mwseo-overview.php';

$pass = 0; $fail = 0;
function check( $ok, $label ) { global $pass, $fail; if ( $ok ) { ++$pass; } else { ++$fail; echo "FAIL $label\n"; } }

$title = MWSEO_Overview::check_sql( 'title_length', 'wp_posts.ID' );
$desc  = MWSEO_Overview::check_sql( 'desc_length', 'wp_posts.ID' );
check( false !== strpos( $title, 'CHAR_LENGTH( mwo_chk_title.meta_value ) > 60' ), 'title: longer than 60 characters' );
check( false !== strpos( $desc, 'CHAR_LENGTH( mwo_chk_desc.meta_value ) > 155' ), 'description: longer than 155 characters' );
check( 0 === preg_match( '/CHAR_LENGTH\\([^)]*\\)\\s*<(?!>)/', $title . $desc ), 'the long checks do not look at a short value' );
$ts = MWSEO_Overview::check_sql( 'title_short', 'wp_posts.ID' );
$ds = MWSEO_Overview::check_sql( 'desc_short', 'wp_posts.ID' );
check( false !== strpos( $ts, 'CHAR_LENGTH( mwo_chk_title_short.meta_value ) < 20' ), 'title: shorter than 20 characters is very short' );
check( false !== strpos( $ds, 'CHAR_LENGTH( mwo_chk_desc_short.meta_value ) < 70' ), 'description: shorter than 70 characters is very short' );
check( false !== strpos( $ts, "<> ''" ) && false !== strpos( $ds, "<> ''" ), 'an empty value is not "very short": it is not set' );
check( 0 === preg_match( '/CHAR_LENGTH\\([^)]*\\)\\s*>/', $ts . $ds ), 'the short checks do not look at a long value' );
check( 20 < MWSEO_Overview::TITLE_MAX && MWSEO_Overview::TITLE_SHORT < MWSEO_Overview::TITLE_MAX && MWSEO_Overview::DESC_SHORT < MWSEO_Overview::DESC_MAX, 'nothing between the short and the long end is flagged: the short limits are far below the long ones' );
check( false !== strpos( $title, "<> ''" ) && false !== strpos( $desc, "<> ''" ), 'an empty value is still not a length matter' );
check( false !== strpos( $title, "'_mwseo_title'" ) && false !== strpos( $desc, "'_mwseo_desc'" ), 'each looks at its own stored field' );
check( ! defined( 'MWSEO_Overview::TITLE_MIN' ) && ! defined( 'MWSEO_Overview::DESC_MIN' ), 'the 50-60 and 120-155 bands are gone' );
check( array( 'variables', 'title_length', 'desc_length', 'title_short', 'desc_short' ) === MWSEO_Overview::CHECKS, 'the 1.3.0 filter keys are kept, so saved filter links keep working; the short ones are new' );
$vars = MWSEO_Overview::check_sql( 'variables', 'wp_posts.ID' );
check( false !== strpos( $vars, "REGEXP '%[A-Za-z0-9_]+%'" ) || false !== strpos( $vars, 'REGEXP' ), 'the template-variable check is still there' );

echo "$pass passed; $fail failed. Isolated PHP; not WordPress runtime verification.\n";
exit( $fail ? 1 : 0 );
