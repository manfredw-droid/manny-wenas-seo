<?php
/**
 * CI helper: a post to open in the block editor, and the admin password from MWSEO_CI_ADMIN_PASSWORD.
 *
 * Usage: MWSEO_PREFIX=... MWSEO_CI_ADMIN_PASSWORD=... php tests/ci/editor-fixture.php /path/to/wordpress
 * Prints: post with headings, post without, published post, published page, and a taken slug. Throwaway CI sites only.
 */
if ( 'cli' !== PHP_SAPI || empty( $argv[1] ) || '' === (string) getenv( 'MWSEO_CI_ADMIN_PASSWORD' ) ) {
	fwrite( STDERR, "Usage: MWSEO_CI_ADMIN_PASSWORD=... php tests/ci/editor-fixture.php /path/to/wordpress\n" );
	exit( 2 );
}
require rtrim( $argv[1], '/' ) . '/wp-load.php';
wp_set_password( (string) getenv( 'MWSEO_CI_ADMIN_PASSWORD' ), 1 );
$mwseo_ci_content = implode(
	"\n",
	array(
		'<!-- wp:paragraph --><p>Carlos Alcaraz won his second Australian Open title on Sunday, beating Jannik Sinner in four sets.</p><!-- /wp:paragraph -->',
		'<!-- wp:heading --><h2 class="wp-block-heading">How the final turned</h2><!-- /wp:heading -->',
		'<!-- wp:paragraph --><p>Sinner led by a set and a break before Alcaraz found his range.</p><!-- /wp:paragraph -->',
		'<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">The 14-minute game</h3><!-- /wp:heading -->',
		'<!-- wp:paragraph --><p>Eight deuces, three break points saved.</p><!-- /wp:paragraph -->',
		'<!-- wp:heading --><h2 class="wp-block-heading">What it means for the rankings</h2><!-- /wp:heading -->',
		'<!-- wp:paragraph --><p>Alcaraz returns to world number one.</p><!-- /wp:paragraph -->',
	)
);
$mwseo_ci_id = wp_insert_post(
	array(
		'post_title'   => 'Alcaraz beats Sinner for second Australian Open title',
		'post_content' => $mwseo_ci_content,
		'post_status'  => 'draft',
		'post_author'  => 1,
	)
);
update_post_meta( $mwseo_ci_id, '_mwseo_focus', 'Alcaraz Australian Open final' );
update_post_meta( $mwseo_ci_id, '_mwseo_desc', 'Alcaraz came from a set and a break down to beat Sinner in the Australian Open final.' );
// No welcome guide over the editor.
update_user_meta(
	1,
	$GLOBALS['wpdb']->get_blog_prefix() . 'persisted_preferences',
	array(
		'core/edit-post' => array( 'welcomeGuide' => false ),
		'core'           => array( 'welcomeGuide' => false ),
		'_modified'      => gmdate( 'c' ),
	)
);
// A second post without headings, for Go to: Headings when there is nothing to go to.
$mwseo_ci_plain = wp_insert_post(
	array(
		'post_title'   => 'A post without subheadings',
		'post_content' => '<!-- wp:paragraph --><p>Only one paragraph, and no subheadings at all in this post.</p><!-- /wp:paragraph -->',
		'post_status'  => 'draft',
		'post_author'  => 1,
	)
);
update_post_meta( $mwseo_ci_plain, '_mwseo_focus', 'subheadings' );
// For the slug field: a published post, a published page (no old-slug redirects for pages), and a
// published post whose slug is taken, so saving the same slug elsewhere gets a suffix.
$mwseo_ci_run = substr( md5( uniqid( '', true ) ), 0, 6 );
$mwseo_ci_pub = wp_insert_post( array( 'post_title' => 'A published post', 'post_content' => '<!-- wp:paragraph --><p>Published text.</p><!-- /wp:paragraph -->', 'post_status' => 'publish', 'post_author' => 1, 'post_name' => 'published-' . $mwseo_ci_run ) );
$mwseo_ci_page = wp_insert_post( array( 'post_title' => 'A published page', 'post_type' => 'page', 'post_content' => '<!-- wp:paragraph --><p>Page text.</p><!-- /wp:paragraph -->', 'post_status' => 'publish', 'post_author' => 1, 'post_name' => 'page-' . $mwseo_ci_run ) );
wp_insert_post( array( 'post_title' => 'Slug taken', 'post_content' => 'x', 'post_status' => 'publish', 'post_author' => 1, 'post_name' => 'taken-' . $mwseo_ci_run ) );
echo (int) $mwseo_ci_id . ' ' . (int) $mwseo_ci_plain . ' ' . (int) $mwseo_ci_pub . ' ' . (int) $mwseo_ci_page . ' taken-' . $mwseo_ci_run;
