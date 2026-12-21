<?php
/**
 * 1.4.1 independent-review regressions without a database:
 *  - Abilities API: explicit empty values stay empty, writes are verified, post ID 0 is refused;
 *  - Search Console: no cached data after disconnect, reconnect or a property change;
 *  - media index: nothing runs without an image or video sitemap, a failed query is not "done",
 *    switching a media sitemap on starts a fresh read;
 *  - new subsite of a network-activated install gets the current defaults;
 *  - listing caches are dropped on every change that decides what is listed.
 * php tests/review-141.php [source-root]
 * Production classes; WordPress helpers in memory. No WordPress runtime.
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MWSEO_FILE', __FILE__ );
class WP_Error { public $code; public function __construct( $c = '', $m = '', $d = '' ) { $this->code = $c; } }
class WP_Post { public $ID; public $post_type = 'post'; public $post_status = 'publish'; public function __construct( $id ) { $this->ID = $id; } }
class WP_Query { public $posts = array(); public function __construct( $a = array() ) { $GLOBALS['last_args'] = $a; $all = $GLOBALS['kp_posts'] ?? array(); $pp = (int) $a['posts_per_page']; $this->posts = array_slice( $all, ( ( $a['paged'] ?? 1 ) - 1 ) * $pp, $pp ); } }
function remove_filter() {}
function get_the_title( $p ) { return 't' . $p->ID; }
function get_permalink( $p ) { return 'https://x/' . $p->ID; }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function __( $t, $d = '' ) { return $t; }
$GLOBALS['db']   = array();
$GLOBALS['tr']   = array();
$GLOBALS['meta'] = array();
$GLOBALS['posts'] = array( 5 => new WP_Post( 5 ), 6 => new WP_Post( 6 ) );
$GLOBALS['can']   = array( 5 => true, 6 => false );
$GLOBALS['global_post'] = new WP_Post( 5 );
$GLOBALS['hooks'] = array();
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['db'] ) ? $GLOBALS['db'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { if ( ! empty( $GLOBALS['fail_option'] ) && 'mwseo_options' === $k ) { return false; } $old = get_option( $k, null ); $GLOBALS['db'][ $k ] = $v; if ( $old !== $v ) { do_action( 'update_option_' . $k, $old, $v ); } return true; }
function add_option( $k, $v, $d = '', $a = null ) { $GLOBALS['db'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['db'][ $k ] ); return true; }
function get_site_option( $k, $d = false ) { return $d; }
function is_multisite() { return ! empty( $GLOBALS['ms'] ); }
function get_bloginfo( $s ) { return 'Disposable'; }
function wp_parse_args( $a, $d = array() ) { return array_merge( $d, (array) $a ); }
function home_url( $p = '' ) { return 'https://disposable.example' . $p; }
function set_transient( $k, $v, $t ) { $GLOBALS['tr'][ $k ] = $v; return true; }
function get_transient( $k ) { return array_key_exists( $k, $GLOBALS['tr'] ) ? $GLOBALS['tr'][ $k ] : false; }
function delete_transient( $k ) { unset( $GLOBALS['tr'][ $k ] ); return true; }
function add_action( $h, $cb, $p = 10, $n = 1 ) { $GLOBALS['hooks'][ $h ][] = $cb; }
function add_filter( $h, $cb, $p = 10, $n = 1 ) { add_action( $h, $cb ); }
function do_action( $h, ...$a ) { foreach ( $GLOBALS['hooks'][ $h ] ?? array() as $cb ) { call_user_func_array( $cb, $a ); } }
function get_post( $id = null ) { if ( 0 === $id || null === $id ) { return $GLOBALS['global_post']; } return $GLOBALS['posts'][ $id ] ?? null; }
function current_user_can( $cap, $id = 0 ) { return $GLOBALS['can'][ $id ] ?? false; }
function get_post_meta( $id, $k, $single = false ) { return $GLOBALS['meta'][ $id ][ $k ] ?? ''; }
function metadata_exists( $t, $id, $k ) { return array_key_exists( $k, $GLOBALS['meta'][ $id ] ?? array() ); }
function wp_slash( $v ) { return is_array( $v ) ? array_map( 'wp_slash', $v ) : ( is_string( $v ) ? addslashes( $v ) : $v ); }
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
// Like WordPress: the value arrives slashed and one level is removed before it is stored.
function update_post_meta( $id, $k, $v ) { if ( ! empty( $GLOBALS['drop_writes'] ) ) { return false; } $GLOBALS['meta'][ $id ][ $k ] = wp_unslash( $v ); return true; }
function delete_post_meta( $id, $k ) { if ( ! empty( $GLOBALS['drop_writes'] ) ) { return false; } unset( $GLOBALS['meta'][ $id ][ $k ] ); return true; }
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function sanitize_textarea_field( $s ) { return trim( (string) $s ); }
function wp_remote_request( $u, $a = array() ) { $GLOBALS['api_calls'][] = $u; return array( 'code' => 200, 'body' => json_encode( array( 'rows' => array( array( 'keys' => array( 'q' ), 'clicks' => 1, 'impressions' => 2, 'position' => 3.14 ) ) ) ) ); }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function apply_filters( $h, $v ) { return $v; }
function wp_schedule_single_event() {}
function _prime_post_caches() {}
function wp_cache_delete() {}
function wp_next_scheduled() { return false; }
function wp_clear_scheduled_hook() {}
function get_post_types() { return array( 'post' => 'post', 'page' => 'page' ); }
function wp_is_post_revision() { return false; }
function wp_is_post_autosave() { return false; }
function plugin_basename( $f ) { return 'manny-wenas-seo/manny-wenas-seo.php'; }
function switch_to_blog() {}
function restore_current_blog() {}

// A $wpdb whose id query can be made to fail or to come back empty.
$GLOBALS['wpdb'] = new class() {
	public $postmeta = 'wp_postmeta'; public $posts = 'wp_posts'; public $last_error = ''; public $mode = 'rows'; public $queries = 0;
	public function prepare( $sql, $args = array() ) { return $sql; }
	public function get_col( $sql ) {
		++$this->queries;
		if ( 'fail' === $this->mode ) { $this->last_error = 'Lost connection to MySQL server'; return array(); }
		$this->last_error = '';
		return 'empty' === $this->mode ? array() : array( '11', '12' );
	}
};
$root = $argv[1] ?? dirname( __DIR__ );
require $root . '/includes/class-mwseo-options.php';
require $root . '/includes/class-mwseo-meta.php';
require $root . '/includes/class-mwseo-gsc.php';
require $root . '/includes/class-mwseo-media-index.php';
class MWSEO_Compat { public static function owns_title_fields() { return false; } public static function rank_math_active() { return false; } }
class MWSEO_Llms_Txt { public static $flushed = 0; public static function flush() { ++self::$flushed; } }
class MWSEO_Rest { public static function analyze_post( $p ) { return array( 'score' => 70, 'state' => 'orange' ); } }
require $root . '/includes/class-mwseo-abilities.php';

$pass = 0; $fail = 0;
function check( $ok, $label ) { global $pass, $fail; if ( $ok ) { ++$pass; } else { ++$fail; echo "FAIL $label\n"; } }
function opts( $o ) { $GLOBALS['db']['mwseo_options'] = $o; MWSEO_Options::flush(); }

// ================= Abilities: capture the registered callbacks =================
$GLOBALS['abil'] = array();
function wp_register_ability( $name, $args ) { $GLOBALS['abil'][ $name ] = $args; }
function wp_register_ability_category() {}
MWSEO_Abilities::register();
$upd  = $GLOBALS['abil']['mwseo/update-seo-meta'];
$get  = $GLOBALS['abil']['mwseo/get-seo-meta'];
check( isset( $upd['permission_callback'] ), 'abilities registered' );

// Post ID 0: refused, also for someone who may edit posts in general; unknown IDs too.
$GLOBALS['can'][0] = true; // "may edit posts" must not be enough
check( false === $upd['permission_callback']( array( 'post_id' => 0 ) ), 'permission: post ID 0 is refused (get_post(0) would be the global post)' );
check( false === $upd['permission_callback']( array() ), 'permission: a missing post ID is refused' );
check( false === $upd['permission_callback']( array( 'post_id' => 999 ) ), 'permission: a post that does not exist is refused' );
check( false === $upd['permission_callback']( array( 'post_id' => 6 ) ), 'permission: a post the caller cannot edit is refused' );
check( true === $upd['permission_callback']( array( 'post_id' => 5 ) ), 'permission: a real post the caller can edit is allowed' );
check( 1 === $upd['input_schema']['properties']['post_id']['minimum'], 'schema: post_id has a minimum of 1' );
check( 1 === $get['input_schema']['properties']['post_id']['minimum'], 'schema: the read abilities too' );

// Explicit empty values stay empty although an imported Yoast value exists.
$GLOBALS['meta'][5] = array( '_yoast_wpseo_focuskw' => 'old yoast phrase', '_yoast_wpseo_metadesc' => 'old yoast description' );
check( 'old yoast phrase' === MWSEO_Meta::get( 5, 'focus' ), 'fixture: the imported keyphrase is visible while ours is absent' );
$r = $upd['execute_callback']( array( 'post_id' => 5, 'focus' => '', 'related' => array() ) );
check( ! is_wp_error( $r ), 'update with empty focus and related succeeds' );
check( '' === MWSEO_Meta::get( 5, 'focus' ), 'a deliberately cleared keyphrase does not bring the Yoast one back' );
check( array_key_exists( '_mwseo_focus', $GLOBALS['meta'][5] ) && '' === $GLOBALS['meta'][5]['_mwseo_focus'], 'the clear is stored as an empty row, like the editor does' );
check( array() === MWSEO_Meta::get( 5, 'related' ), 'related cleared' );
$r = $upd['execute_callback']( array( 'post_id' => 5, 'desc' => '' ) );
check( '' === MWSEO_Meta::get( 5, 'desc' ), 'a cleared description does not bring the Yoast one back' );
// Only supplied fields change.
$GLOBALS['meta'][5]['_mwseo_title'] = 'Keep me';
$upd['execute_callback']( array( 'post_id' => 5, 'focus' => 'new phrase' ) );
check( 'Keep me' === $GLOBALS['meta'][5]['_mwseo_title'] && 'new phrase' === MWSEO_Meta::get( 5, 'focus' ), 'only supplied fields change' );
// Booleans.
$upd['execute_callback']( array( 'post_id' => 5, 'noindex' => true, 'nofollow' => true ) );
check( true === MWSEO_Meta::get( 5, 'noindex' ) && true === MWSEO_Meta::get( 5, 'nofollow' ), 'noindex and nofollow can be set' );
$upd['execute_callback']( array( 'post_id' => 5, 'noindex' => false ) );
check( false === MWSEO_Meta::get( 5, 'noindex' ) && true === MWSEO_Meta::get( 5, 'nofollow' ), 'noindex can be cleared without touching nofollow' );
// A write that does not stick is reported, not claimed.
$GLOBALS['meta'][5] = array();
$GLOBALS['drop_writes'] = true;
$r = $upd['execute_callback']( array( 'post_id' => 5, 'title' => 'Will not be saved' ) );
check( is_wp_error( $r ) && 'mwseo_write_failed' === $r->code, 'a write that did not stick is reported as an error' );
$GLOBALS['drop_writes'] = false;
$r = $upd['execute_callback']( array( 'post_id' => 5, 'title' => 'Saved' ) );
check( ! is_wp_error( $r ) && 70 === $r['score'], 'a write that sticks returns the analysis' );

// An empty value that did not stick must not look like a success (a missing row also reads as empty).
$GLOBALS['meta'][5] = array( '_yoast_wpseo_focuskw' => 'old' );
$GLOBALS['drop_writes'] = true;
$r = $upd['execute_callback']( array( 'post_id' => 5, 'focus' => '' ) );
check( is_wp_error( $r ) && 'mwseo_write_failed' === $r->code, 'an empty write that did not stick is reported as an error' );
$GLOBALS['drop_writes'] = false;
$r = $upd['execute_callback']( array( 'post_id' => 5, 'focus' => '', 'related' => array() ) );
check( ! is_wp_error( $r ), 'an empty write that sticks succeeds' );

// keyphrase_only: whitespace is not a keyphrase, and the limit is filled from later batches.
$list = $GLOBALS['abil']['mwseo/list-low-scoring-posts'];
$GLOBALS['kp_posts'] = array();
for ( $i = 1; $i <= 130; $i++ ) {
	$GLOBALS['kp_posts'][] = new WP_Post( 1000 + $i );
	$GLOBALS['meta'][ 1000 + $i ] = array( '_mwseo_focus' => $i <= 110 ? '   ' : 'kw' . $i );
}
$res = $list['execute_callback']( array( 'keyphrase_only' => true, 'limit' => 5 ) );
check( 5 === count( $res ) && ! in_array( false, array_column( $res, 'keyphrase_active' ), true ), 'keyphrase_only: five results, all with an active keyphrase, although the first 110 candidates held only spaces' );
$res = $list['execute_callback']( array( 'keyphrase_only' => true, 'limit' => 100 ) );
check( 20 === count( $res ), 'keyphrase_only: exactly the 20 posts that qualify' );

// Backslashes survive the write (update_post_meta() unslashes what it is given).
$upd['execute_callback']( array( 'post_id' => 5, 'title' => 'C:\\temp \\ and back', 'desc' => 'a\\nb', 'related' => array( 'x\\y' ) ) );
check( 'C:\\temp \\ and back' === MWSEO_Meta::get( 5, 'title' ) && 'a\\nb' === MWSEO_Meta::get( 5, 'desc' ) && array( 'x\\y' ) === MWSEO_Meta::get( 5, 'related' ), 'abilities: backslashes in title, description and related keyphrases are kept' );
// Paging: a stable order, and no cap on the number of candidates that are looked at.
check( array( 'meta_value_num' => 'ASC', 'ID' => 'ASC' ) === $GLOBALS['last_args']['orderby'], 'list: equal scores are ordered by ID' );
$GLOBALS['kp_posts'] = array();
for ( $i = 1; $i <= 6003; $i++ ) {
	$GLOBALS['kp_posts'][] = new WP_Post( 5000 + $i );
	$GLOBALS['meta'][ 5000 + $i ] = array( '_mwseo_focus' => $i <= 6000 ? ' ' : 'kw' );
}
$res = $list['execute_callback']( array( 'keyphrase_only' => true, 'limit' => 3 ) );
check( 3 === count( $res ), 'keyphrase_only: qualifying posts after 6000 candidates are still found' );

// Migration: not recorded as done when the settings did not get saved.
$GLOBALS['db'] = array( 'mwseo_options' => array( 'org_name' => 'Old' ) );
$GLOBALS['fail_option'] = true;
MWSEO_Options::flush();
MWSEO_Options::migrate_defaults();
check( ! isset( $GLOBALS['db']['mwseo_defaults_rev'] ), 'migration: a save that failed does not mark the migration as done' );
$GLOBALS['fail_option'] = false;
MWSEO_Options::migrate_defaults();
check( 2 === (int) $GLOBALS['db']['mwseo_defaults_rev'] && 1 === $GLOBALS['db']['mwseo_options']['sitemap_tags'], 'migration: tried again on the next request, then recorded' );

// ================= Search Console cache =================
$GLOBALS['api_calls'] = array();
opts( array( 'gsc_property' => 'sc-domain:example.com' ) );
check( is_wp_error( MWSEO_Gsc::page_queries( 'https://disposable.example/a/' ) ), 'gsc: not connected, nothing is served' );
$GLOBALS['db']['mwseo_gsc'] = array( 'access_token' => 'x', 'expires' => time() + 3000, 'refresh_token' => 'r' );
$rows = MWSEO_Gsc::page_queries( 'https://disposable.example/a/' );
check( is_array( $rows ) && 1 === count( $rows ) && 1 === count( $GLOBALS['api_calls'] ), 'gsc: connected, fetched once' );
MWSEO_Gsc::page_queries( 'https://disposable.example/a/' );
check( 1 === count( $GLOBALS['api_calls'] ), 'gsc: second call comes from the cache' );
// Another property must not see the first property's data.
opts( array( 'gsc_property' => 'https://other.example/' ) );
MWSEO_Gsc::page_queries( 'https://disposable.example/a/' );
check( 2 === count( $GLOBALS['api_calls'] ), 'gsc: a changed property fetches again, never the old property\'s cache' );
opts( array( 'gsc_property' => 'sc-domain:example.com' ) );
check( 2 === count( $GLOBALS['api_calls'] ) && is_array( MWSEO_Gsc::page_queries( 'https://disposable.example/a/' ) ) && 2 === count( $GLOBALS['api_calls'] ), 'gsc: going back finds that property\'s own cache' );
// Disconnect.
unset( $GLOBALS['db']['mwseo_gsc'] );
MWSEO_Gsc::forget_cache();
check( is_wp_error( MWSEO_Gsc::page_queries( 'https://disposable.example/a/' ) ), 'gsc: after disconnecting, old cached data is not served' );
// Reconnect (possibly another account): a fresh fetch, not the data cached before the disconnect.
$GLOBALS['db']['mwseo_gsc'] = array( 'access_token' => 'y', 'expires' => time() + 3000, 'refresh_token' => 's' );
MWSEO_Gsc::forget_cache();
MWSEO_Gsc::page_queries( 'https://disposable.example/a/' );
check( 3 === count( $GLOBALS['api_calls'] ), 'gsc: after reconnecting the data is fetched again' );
$src = file_get_contents( $root . '/includes/class-mwseo-gsc.php' );
check( 1 === preg_match( '/mwseo_gsc_disconnect.*?delete_option\( self::TOKENS \);\s*self::forget_cache\(\);/s', $src ), 'gsc: the disconnect handler clears the cache' );
check( 1 === preg_match( '/update_option\(\s*self::TOKENS,.*?self::forget_cache\(\);/s', $src ), 'gsc: a new connection clears the cache' );

// ================= Media index =================
opts( array( 'sitemap_images' => 0, 'sitemap_videos' => 0 ) );
$GLOBALS['wpdb']->queries = 0;
MWSEO_Media_Index::step( 5 );
check( 0 === $GLOBALS['wpdb']->queries, 'media: no image and no video sitemap, no content is read' );
check( false === MWSEO_Media_Index::enabled(), 'media: disabled when both sitemaps are off' );
$GLOBALS['meta'][9] = array();
MWSEO_Media_Index::on_save( 9, new WP_Post( 9 ) );
MWSEO_Media_Index::on_meta( 1, 9, '_thumbnail_id' );
check( array() === $GLOBALS['meta'][9], 'media: saving a post sets no flags while both are off' );
opts( array( 'sitemap_images' => 0, 'sitemap_videos' => 1 ) );
check( true === MWSEO_Media_Index::enabled(), 'media: the video sitemap alone enables it' );
MWSEO_Media_Index::init();
// A failed query is not the end of the content.
$GLOBALS['db']['mwseo_media_index'] = array( 'version' => '1', 'types' => array( 'page', 'post' ), 'cursor' => 40, 'done' => false, 'epoch' => '0' );
$GLOBALS['wpdb']->mode = 'fail';
MWSEO_Media_Index::step( 0.01 );
check( false === MWSEO_Media_Index::ready(), 'media: a failed database query does not mark the index complete' );
check( 40 === $GLOBALS['db']['mwseo_media_index']['cursor'], 'media: and the progress stays where it was' );
unset( $GLOBALS['tr']['mwseo_media_index_lock'] );
$GLOBALS['wpdb']->mode = 'empty';
MWSEO_Media_Index::step( 0.01 );
check( true === MWSEO_Media_Index::ready(), 'media: an empty answer from a healthy query is the end of the content' );
// Switching a media sitemap on starts a fresh read; switching others does not.
$GLOBALS['db']['mwseo_media_index'] = array( 'version' => '1', 'types' => array( 'page', 'post' ), 'cursor' => 40, 'done' => true, 'epoch' => '0' );
opts( array( 'sitemap_images' => 0, 'sitemap_videos' => 0 ) );
update_option( 'mwseo_options', array( 'sitemap_images' => 0, 'sitemap_videos' => 0, 'sitemap_tags' => 1 ) );
check( isset( $GLOBALS['db']['mwseo_media_index'] ), 'media: an unrelated setting does not restart the read' );
update_option( 'mwseo_options', array( 'sitemap_images' => 1, 'sitemap_videos' => 0, 'sitemap_tags' => 1 ) );
check( ! isset( $GLOBALS['db']['mwseo_media_index'] ), 'media: switching the image sitemap on starts a fresh read (flags were not kept current)' );

// ================= New subsite of a network-activated install =================
function is_plugin_active_for_network() { return true; }
$GLOBALS['db'] = array();
MWSEO_Options::flush();
MWSEO_Options::new_site( (object) array( 'blog_id' => 3 ) );
check( ! isset( $GLOBALS['db']['mwseo_options'] ), 'subsite: nothing happens outside multisite' );
$GLOBALS['ms'] = true;
MWSEO_Options::new_site( (object) array( 'blog_id' => 3 ) );
check( isset( $GLOBALS['db']['mwseo_options'] ) && 0 === $GLOBALS['db']['mwseo_options']['sitemap_tags'] && 0 === $GLOBALS['db']['mwseo_options']['llms_enabled'], 'subsite: a new site starts with the current defaults (optional output off)' );
check( MWSEO_Options::DEFAULTS_REV === (int) $GLOBALS['db']['mwseo_defaults_rev'], 'subsite: and is recorded as being on the current revision' );
MWSEO_Options::migrate_defaults();
check( 0 === $GLOBALS['db']['mwseo_options']['sitemap_tags'], 'subsite: the upgrade migration does not pin the old defaults on it' );
$GLOBALS['db'] = array( 'mwseo_options' => array( 'sitemap_tags' => 1, 'org_name' => 'Kept' ) );
MWSEO_Options::new_site( (object) array( 'blog_id' => 4 ) );
check( 1 === $GLOBALS['db']['mwseo_options']['sitemap_tags'] && 'Kept' === $GLOBALS['db']['mwseo_options']['org_name'], 'subsite: an existing row is never overwritten' );
$GLOBALS['ms'] = false;
$src = file_get_contents( $root . '/includes/class-mwseo-plugin.php' );
check( false !== strpos( $src, "'wp_initialize_site'" ), 'subsite: the hook is registered by the plugin' );

// ================= Listing caches =================
MWSEO_Llms_Txt::$flushed = 0;
MWSEO_Meta::init();
foreach ( array( 'deleted_post' => array( 5 ), 'save_post' => array( 5, new WP_Post( 5 ) ) ) as $hook => $args ) {
	$before = MWSEO_Llms_Txt::$flushed;
	do_action( $hook, ...$args );
	check( MWSEO_Llms_Txt::$flushed > $before, "llms/sitemap cache is dropped on $hook" );
}
foreach ( array( '_mwseo_noindex', '_mwseo_cornerstone', '_mwseo_desc', '_mwseo_title' ) as $key ) {
	foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
		$before = MWSEO_Llms_Txt::$flushed;
		do_action( $hook, 1, 5, $key, 'x' );
		check( MWSEO_Llms_Txt::$flushed > $before, "cache is dropped when $key changes ($hook)" );
	}
}
$before = MWSEO_Llms_Txt::$flushed;
do_action( 'updated_post_meta', 1, 5, '_mwseo_score', '70' );
check( MWSEO_Llms_Txt::$flushed === $before, 'a stored score does not drop the cache' );
$src = file_get_contents( $root . '/includes/class-mwseo-llms-txt.php' );
check( false !== strpos( $src, "add_action( 'update_option_' . MWSEO_Options::KEY" ), 'llms.txt: any saved setting drops the cache' );

echo "$pass passed; $fail failed. Isolated PHP; not WordPress runtime verification.\n";
exit( $fail ? 1 : 0 );
