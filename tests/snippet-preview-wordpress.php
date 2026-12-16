<?php
/**
 * 1.2: the editor's snippet preview (MWSEO_Head::preview()) equals the tags the site prints.
 * php tests/snippet-preview-wordpress.php /disposable/site/wp-load.php
 *
 * Disposable equinox_ site with Manny active, served over HTTP at the site URL (tests/ci/run-wordpress.sh
 * starts the server). For each case the preview is requested through the editor's REST route
 * (POST /mwseo/v1/analyze, as the editor sends it) from unsaved values; the values are then saved, and
 * the preview must equal the <title> and meta description of the page the site serves: to a visitor,
 * or to the logged-in administrator for a private post.
 */
require $argv[1];
if ( 0 !== strpos( $wpdb->prefix, 'equinox_' ) ) {
	throw new RuntimeException( 'Disposable equinox_ prefix required' );
}
wp_set_current_user( 1 );
if ( wp_get_theme( 'twentytwentyfive' )->exists() ) {
	switch_theme( 'twentytwentyfive' );
}
$checks   = 0;
$failures = 0;
$made     = array();
function sp_check( $ok, $label ) {
	global $checks, $failures;
	++$checks;
	if ( ! $ok ) {
		++$failures;
	}
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $label . "\n";
}
register_shutdown_function( static function () use ( &$made ) {
	foreach ( $made as $id ) {
		wp_delete_post( $id, true );
	}
	delete_option( 'show_on_front' );
	delete_option( 'page_on_front' );
} );
add_shortcode( 'sp_box', static function () { return '<em>boxed</em>'; } );
// The server process does not run this file, so the shortcode is registered there by a must-use plugin.
$mu = WP_CONTENT_DIR . '/mu-plugins/sp-shortcode.php';
wp_mkdir_p( dirname( $mu ) );
file_put_contents( $mu, "<?php add_shortcode( 'sp_box', static function () { return '<em>boxed</em>'; } );\n" );
register_shutdown_function( static function () use ( $mu ) { @unlink( $mu ); } );

/**
 * <title> and meta description of a URL as served: to a visitor, or with the administrator's login cookie.
 * 'desc' is null when the page has no description tag; a page that is not 200 throws.
 */
function sp_fetch( $url, $as_admin = false ) {
	$args = array( 'timeout' => 20, 'redirection' => 0 );
	if ( $as_admin ) {
		$args['cookies'] = array( new WP_Http_Cookie( array( 'name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie( 1, time() + 600, 'logged_in' ) ) ) );
	}
	$res = wp_remote_get( $url, $args );
	if ( is_wp_error( $res ) ) {
		throw new RuntimeException( $res->get_error_message() );
	}
	if ( 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		throw new RuntimeException( "$url answered " . wp_remote_retrieve_response_code( $res ) );
	}
	$html = wp_remote_retrieve_body( $res );
	preg_match( '#<title>(.*?)</title>#s', $html, $t );
	preg_match( '#<meta name="description" content="([^"]*)"#', $html, $d );
	return array(
		'title' => isset( $t[1] ) ? html_entity_decode( trim( $t[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : null,
		'desc'  => isset( $d[1] ) ? html_entity_decode( $d[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : null,
	);
}

/** The preview through the REST route, with the payload the editor sends (see companion-core.js). */
function sp_rest_preview( $id, array $edits ) {
	$post    = get_post( $id );
	$preview = array(
		'post_title'   => isset( $edits['post_title'] ) ? $edits['post_title'] : $post->post_title,
		'post_excerpt' => isset( $edits['post_excerpt'] ) ? $edits['post_excerpt'] : $post->post_excerpt,
		'protected'    => '' !== ( isset( $edits['post_password'] ) ? $edits['post_password'] : $post->post_password ),
		'meta'         => isset( $edits['meta'] ) ? $edits['meta'] : array(),
	);
	$req = new WP_REST_Request( 'POST', '/mwseo/v1/analyze' );
	$req->set_body_params(
		array(
			'post_id' => $id,
			'content' => isset( $edits['post_content'] ) ? $edits['post_content'] : $post->post_content,
			'slug'    => isset( $edits['post_name'] ) ? $edits['post_name'] : $post->post_name,
			'title'   => '',
			'desc'    => '',
			'focus'   => '',
			'related' => array(),
			'preview' => $preview,
		)
	);
	$res  = rest_do_request( $req );
	$data = $res->get_data();
	if ( 200 !== $res->get_status() || ! isset( $data['preview'] ) ) {
		throw new RuntimeException( 'analyze returned ' . $res->get_status() . ' without a preview' );
	}
	return $data['preview'];
}

/**
 * One case: create a post with $saved, preview it with $edits (unsaved), save the edits, compare.
 */
function sp_case( $label, array $saved, array $meta_saved, array $edits, $as_admin = false ) {
	global $made;
	$id     = wp_insert_post( $saved + array( 'post_status' => 'publish', 'post_type' => 'post', 'post_author' => 1 ) );
	$made[] = $id;
	foreach ( $meta_saved as $key => $value ) {
		update_post_meta( $id, $key, $value );
	}
	$preview = sp_rest_preview( $id, $edits );
	// Save the edits as the editor would.
	$update = array( 'ID' => $id );
	foreach ( array( 'post_title', 'post_excerpt', 'post_content', 'post_name', 'post_password' ) as $field ) {
		if ( isset( $edits[ $field ] ) ) {
			$update[ $field ] = $edits[ $field ];
		}
	}
	if ( count( $update ) > 1 ) {
		$saved_ok = wp_update_post( wp_slash( $update ), true );
		sp_check( ! is_wp_error( $saved_ok ), "$label: the edits save (control)" );
	}
	foreach ( isset( $edits['meta'] ) ? $edits['meta'] : array() as $key => $value ) {
		update_post_meta( $id, '_mwseo_' . $key, wp_slash( $value ) );
	}
	clean_post_cache( $id );
	$real = sp_fetch( get_permalink( $id ), $as_admin );
	$how  = $as_admin ? 'page served to the administrator' : 'page served';
	sp_check( null !== $real['title'] && $preview['title'] === $real['title'], "$label: title equals the $how (" . var_export( $real['title'], true ) . ( $preview['title'] !== $real['title'] ? ' vs preview ' . var_export( $preview['title'], true ) : '' ) . ')' );
	// An empty preview description must mean: no description tag at all; otherwise the tag must match.
	$served = null === $real['desc'] ? '' : $real['desc'];
	$tag_ok = '' === $preview['desc'] ? null === $real['desc'] : $preview['desc'] === $real['desc'];
	sp_check( $tag_ok, "$label: description equals the $how" . ( $tag_ok ? '' : ' (' . var_export( $real['desc'], true ) . ' vs preview ' . var_export( $preview['desc'], true ) . ')' ) );
	return array( $id, $preview, $real );
}

$body = '<!-- wp:paragraph --><p>First paragraph with a [sp_box] shortcode and <strong>bold</strong> words.</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>Second paragraph that goes on for a while so the fallback description has to be trimmed to twenty-eight words, which is what the frontend does.</p><!-- /wp:paragraph -->';

sp_case( 'template title, content fallback', array( 'post_title' => 'Saved title', 'post_content' => 'old' ), array(), array( 'post_title' => 'Edited & "quoted" title', 'post_content' => $body ) );
sp_case( 'unsaved SEO title with variables', array( 'post_title' => 'Base' ), array(), array( 'post_title' => 'Base', 'meta' => array( 'title' => '%%title%% (report) %%sep%% %%sitename%%' ) ) );
sp_case( 'explicit description with markup', array( 'post_title' => 'Markup' ), array(), array( 'meta' => array( 'desc' => 'A <b>bold</b> claim & more' ) ) );
sp_case( 'excerpt as description', array( 'post_title' => 'Excerpt', 'post_content' => $body ), array(), array( 'post_excerpt' => 'The hand-written excerpt.' ) );
[ $untitled ] = sp_case( 'untitled post, title from the slug', array( 'post_title' => 'Temporary', 'post_name' => 'from-the-slug', 'post_content' => 'Text.' ), array(), array( 'post_title' => '' ) );
sp_case( 'legacy Yoast title with an unresolved variable', array( 'post_title' => 'Legacy' ), array( '_yoast_wpseo_title' => '%%title%% %%page%% %%sep%% %%sitename%%' ), array() );
sp_case( 'legacy Yoast title that resolves', array( 'post_title' => 'Legacy two' ), array( '_yoast_wpseo_title' => 'Custom %%title%%' ), array() );
sp_case( 'own empty SEO title row beats a legacy title', array( 'post_title' => 'Own row' ), array( '_yoast_wpseo_title' => 'Yoast wording' ), array( 'meta' => array( 'title' => '' ) ) );
sp_case( 'password-protected post', array( 'post_title' => 'Secret', 'post_content' => $body ), array(), array( 'post_password' => 'pw' ) );
sp_case( 'private post', array( 'post_title' => 'Private one', 'post_status' => 'private', 'post_content' => $body ), array(), array(), true );
// Static front page: the homepage title, not the page title.
[ $front ] = sp_case( 'page before it is the front page', array( 'post_title' => 'Home page', 'post_type' => 'page', 'post_content' => $body ), array(), array() );
update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $front );
$preview = sp_rest_preview( $front, array() );
$real    = sp_fetch( home_url( '/' ) );
sp_check( $preview['title'] === $real['title'], 'static front page: preview title equals the served homepage <title> (' . var_export( $real['title'], true ) . ')' );

// The password itself is never needed: the route only takes whether there is one.
$protected_only = sp_rest_preview( $untitled, array( 'post_password' => 'not sent' ) );
sp_check( 0 === strpos( $protected_only['title'], 'Protected: ' ) && '' === $protected_only['desc'], 'a protected flag alone gives the protected title and no fallback description' );

// The preview writes nothing.
$before = get_post_meta( $untitled );
sp_rest_preview( $untitled, array( 'post_title' => 'Changed', 'meta' => array( 'title' => 'X', 'desc' => 'Y' ) ) );
clean_post_cache( $untitled );
sp_check( get_post_meta( $untitled ) === $before && '' === get_post( $untitled )->post_title, 'preview stores nothing (meta and post unchanged)' );
sp_check( false === has_filter( 'get_post_metadata' ) || ! has_filter( 'get_post_metadata' ), 'preview removes its metadata filter afterwards' );

echo "WordPress $wp_version / PHP " . PHP_VERSION . ": $checks checks, $failures failures\n";
exit( $failures ? 1 : 0 );
