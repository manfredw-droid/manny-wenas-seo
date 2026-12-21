<?php
/**
 * Link anchor and image alt notices (1.4.0): actual production analyzer and scorer.
 * php tests/link-image-notices.php [source-root]
 *
 * The notices are information only. The contract checked first: they never change
 * the score, the sections, the checks or the verdict. No WordPress runtime.
 */
define( 'ABSPATH', __DIR__ . '/' );
function __( $text, $domain = '' ) { return $text; }
function _n( $single, $plural, $number, $domain = '' ) { return 1 === $number ? $single : $plural; }
function get_locale() { return 'en_US'; }
function wp_parse_args( $args, $defaults = array() ) { return array_merge( $defaults, $args ); }
function strip_shortcodes( $text ) { return $text; }
function wp_strip_all_tags( $text ) { return trim( strip_tags( $text ) ); }
function home_url() { return 'https://disposable.example'; }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
$GLOBALS['mwseo_test_filters'] = array();
function apply_filters( $hook, $value ) {
	$args = func_get_args();
	return isset( $GLOBALS['mwseo_test_filters'][ $hook ] ) ? call_user_func_array( $GLOBALS['mwseo_test_filters'][ $hook ], array_slice( $args, 1 ) ) : $value;
}
$root = $argv[1] ?? dirname( __DIR__ );
require $root . '/includes/class-mwseo-analyzer.php';
require $root . '/includes/class-mwseo-scorer.php';

$checks   = 0;
$failures = 0;
function check( $condition, $label ) {
	global $checks, $failures;
	++$checks;
	if ( ! $condition ) {
		++$failures;
		echo "FAIL $label\n";
	}
}
function notices( $content, $extra = array() ) {
	$result = MWSEO_Scorer::score( array_merge( array(
		'title'   => 'Solar garden notes',
		'desc'    => 'Solar garden notes for a quiet afternoon.',
		'slug'    => 'solar-garden',
		'focus'   => 'solar garden',
		'content' => $content,
	), $extra ) );
	return $result['notices'];
}
function without_notices( $content, $extra = array() ) {
	$result = MWSEO_Scorer::score( array_merge( array(
		'title'   => 'Solar garden notes',
		'desc'    => 'Solar garden notes for a quiet afternoon.',
		'slug'    => 'solar-garden',
		'focus'   => 'solar garden',
		'content' => $content,
	), $extra ) );
	// The word count is the text itself (a web address used as an anchor is more words), not a verdict.
	unset( $result['notices'], $result['words'] );
	return json_encode( $result );
}
function has_notice( $list, $needle ) {
	foreach ( $list as $notice ) {
		if ( false !== strpos( $notice, $needle ) ) {
			return true;
		}
	}
	return false;
}

$body = '<p>Solar garden paths bring calm. Cedar lantern lights the path. River pebble rests nearby.</p><h2>Solar garden notes</h2>';

// ---- Informational only: the score does not move ------------------------------
$clean = $body . '<p>Read our <a href="/guide">local guide</a> and <a href="https://other.example/page">the report</a>.</p><p><img src="/a.jpg" alt="A cedar lantern on a stone path"></p>';
$noisy = $body . '<p>Read our <a href="/guide">click here</a> and <a href="https://other.example/page">https://other.example/page</a>.</p><p><img src="/a.jpg" alt="IMG_1234"></p>';
check( without_notices( $clean ) === without_notices( $noisy ), 'score, sections, checks and verdict are identical with and without the problems' );
check( without_notices( $clean ) === without_notices( $clean, array( 'featured' => array( 'id' => 9, 'alt' => '', 'src' => '/f.jpg' ) ) ), 'a featured image without alt does not change the score either' );

// ---- A clean post gets no new notices -----------------------------------------
$base = notices( $clean );
check( ! has_notice( $base, 'anchor' ) && ! has_notice( $base, 'alt text' ) && ! has_notice( $base, 'web address' ), 'a clean post gets no link or image notices' );
check( ! has_notice( notices( $body ), 'anchor' ), 'no links, no anchor notices' );

// ---- Anchors -------------------------------------------------------------------
$n = notices( $body . '<p><a href="/a">click here</a> <a href="/b">Read more.</a> <a href="/c">klik hier</a> <a href="/d"></a> <a href="/e"> </a></p>' );
check( has_notice( $n, '3 links use generic anchor text: “click here”, “Read more.”, “klik hier”.' ), 'generic anchors are listed, also in Dutch and with punctuation' );
check( has_notice( $n, '2 links have no anchor text.' ), 'empty anchors are counted' );

$n = notices( $body . '<p><a href="https://other.example/x">https://other.example/x</a> <a href="/y">www.example.com/y</a></p>' );
check( has_notice( $n, '2 links use a web address as their anchor text.' ), 'bare URLs as anchors' );

$n = notices( $body . '<p><a href="/one">the final</a> and later <a href="/two">the final</a>.</p>' );
check( has_notice( $n, '1 anchor text is used for links to different pages: “the final”.' ), 'same anchor, different internal pages' );

$n = notices( $body . '<p><a href="/one">the final</a> and later <a href="https://disposable.example/one/#part">the final</a> and <a href="/one/?x=1">the final</a>.</p>' );
check( has_notice( $n, 'different pages' ), 'a query string makes a different page' );
$n = notices( $body . '<p><a href="/one">the final</a> and later <a href="https://disposable.example/one/#part">the final</a>.</p>' );
check( ! has_notice( $n, 'different pages' ), 'same page through host, slash and fragment is one page' );
$n = notices( $body . '<p><a href="/one">Federer</a> and <a href="/one">the Swiss</a>.</p>' );
check( ! has_notice( $n, 'different pages' ), 'one page with different anchors is not reported' );
$n = notices( $body . '<p><a href="https://one.example/a">the final</a> and <a href="https://two.example/b">the final</a>.</p>' );
check( ! has_notice( $n, 'different pages' ), 'external links are left alone' );
$n = notices( $body . '<p><a href="/one">here</a> and <a href="/two">here</a>.</p>' );
check( has_notice( $n, 'generic anchor text' ) && ! has_notice( $n, 'different pages' ), 'a generic anchor is reported once, as generic' );

// ---- The parser ----------------------------------------------------------------
$a = MWSEO_Analyzer::anchors( '<p><a href="#top">skip</a><a href="mailto:a@b.c">mail</a><a href="tel:1">tel</a><a>no href</a><a href="/x/">fine</a></p>' );
check( 1 === count( $a ) && 'fine' === $a[0]['text'], 'in-page, mail, phone and href-less anchors are skipped' );
$a = MWSEO_Analyzer::anchors( '<a href="/p"><img src="/i.jpg" alt="A cedar lantern"></a><a href="/q"><img src="/i.jpg"></a><a href="/r">a&nbsp;&amp;&nbsp;b</a>' );
check( 'A cedar lantern' === $a[0]['text'], 'an image link takes the image alt as its anchor' );
check( '' === $a[1]['text'], 'an image link without alt has no anchor text' );
check( 'a & b' === $a[2]['text'], 'entities and non-breaking spaces are normalised' );
$a = MWSEO_Analyzer::anchors( '<a href="https://Disposable.example/Guide/?p=2#x">g</a><a href="https://other.example/G/">o</a>' );
check( '/guide?p=2' === $a[0]['target'] && $a[0]['internal'], 'internal target: no host, slash or fragment, lower case' );
check( ! $a[1]['internal'] && '' === $a[1]['target'], 'external links have no internal target' );

// ---- Image alt text -------------------------------------------------------------
foreach ( array( 'IMG_1234', 'DSC 0042', 'photo', 'Image', 'screenshot', 'cedar-lantern.jpg', 'afbeelding 12', 'Untitled' ) as $junk ) {
	check( MWSEO_Analyzer::junk_alt( $junk ), "junk alt: $junk" );
}
foreach ( array( 'A cedar lantern on a stone path', 'Photo of the 2026 final', 'Image quality test chart', '' ) as $fine ) {
	check( ! MWSEO_Analyzer::junk_alt( $fine ), 'not junk: ' . ( '' === $fine ? '(empty)' : $fine ) );
}
check( MWSEO_Analyzer::junk_alt( 'Cedar Lantern 1024x683', 'https://x.example/uploads/cedar-lantern-1024x683.jpg' ), 'alt equal to the file name' );
check( ! MWSEO_Analyzer::junk_alt( 'Cedar lantern', 'https://x.example/uploads/lantern-0042.jpg' ), 'alt unlike the file name' );

$n = notices( $body . '<p><img src="/a.jpg" alt="IMG_1234"><img src="/b.jpg" alt="photo.png"><img src="/c.jpg" alt="A real description"></p>' );
check( has_notice( $n, '2 images have alt text that looks like a file name or placeholder.' ), 'junk alts are counted' );
$n = notices( $body . '<p><img src="/a.jpg" alt="The lantern"><img src="/b.jpg" alt="The lantern"><img src="/c.jpg" alt="the lantern"></p>' );
check( has_notice( $n, 'All 3 images have the same alt text.' ), 'the same alt on every image' );
$n = notices( $body . '<p><img src="/a.jpg" alt="The lantern"><img src="/b.jpg" alt="The lantern"></p>' );
check( ! has_notice( $n, 'same alt text' ), 'two images are not enough to call it a pattern' );
$n = notices( $body . '<p><img src="/a.jpg" alt="The lantern"><img src="/b.jpg" alt="The path"><img src="/c.jpg"></p>' );
check( ! has_notice( $n, 'same alt text' ) && ! has_notice( $n, 'file name' ), 'different alts and a missing one: left to the scored check' );

// ---- Featured image ------------------------------------------------------------
check( ! has_notice( notices( $clean ), 'featured' ), 'no featured image data, no notice' );
check( ! has_notice( notices( $clean, array( 'featured' => null ) ), 'featured' ), 'no featured image, no notice' );
check( has_notice( notices( $clean, array( 'featured' => array( 'id' => 9, 'alt' => '', 'src' => '/f.jpg' ) ) ), 'The featured image has no alt text.' ), 'featured image without alt' );
check( has_notice( notices( $clean, array( 'featured' => array( 'id' => 9, 'alt' => 'DSC_0042', 'src' => '/f.jpg' ) ) ), 'The featured image has alt text that looks like a file name' ), 'featured image with junk alt' );
check( ! has_notice( notices( $clean, array( 'featured' => array( 'id' => 9, 'alt' => 'The cedar lantern at dusk', 'src' => '/f.jpg' ) ) ), 'featured' ), 'featured image with a real alt' );
check( ! has_notice( notices( $clean, array( 'featured' => array( 'id' => 0, 'alt' => '', 'src' => '' ) ) ), 'featured' ), 'featured image id 0 is no image' );

// ---- Hooks ----------------------------------------------------------------------
$GLOBALS['mwseo_test_filters']['mwseo_generic_anchors'] = function ( $list ) { $list[] = 'This Page'; return $list; };
check( in_array( 'this page', MWSEO_Scorer::generic_anchors(), true ), 'mwseo_generic_anchors adds to the list, lower-cased' );
check( has_notice( notices( $body . '<p><a href="/z">this page</a></p>' ), 'generic anchor text' ), 'a filtered anchor is reported' );
unset( $GLOBALS['mwseo_test_filters']['mwseo_generic_anchors'] );
check( ! in_array( 'this page', MWSEO_Scorer::generic_anchors(), true ), 'the default list is unchanged without the filter' );
$GLOBALS['mwseo_test_filters']['mwseo_notices'] = function ( $notices ) { $notices[] = 'Extra'; return $notices; };
check( has_notice( notices( $clean ), 'Extra' ), 'mwseo_notices can add a notice' );
$GLOBALS['mwseo_test_filters']['mwseo_notices'] = function () { return 'not an array'; };
check( is_array( notices( $clean ) ), 'a filter returning a non-array leaves the notices alone' );
unset( $GLOBALS['mwseo_test_filters']['mwseo_notices'] );

echo "$checks checks, $failures failures. Isolated PHP; not WordPress runtime verification.\n";
exit( $failures ? 1 : 0 );
