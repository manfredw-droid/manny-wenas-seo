<?php
/**
 * 1.2: the interface says "Hive content"; code, keys, hooks and API fields keep "cornerstone".
 *
 * Run: php tests/hive-labels.php [plugin-directory]
 *
 * Reads the translation template (every translatable interface string), the editor scripts and the
 * readme. Isolated: no WordPress needed.
 */
$root   = rtrim( isset( $argv[1] ) ? $argv[1] : dirname( __DIR__ ), '/' );
$checks = 0;
$fails  = 0;
function hive_check( $ok, $label ) {
	global $checks, $fails;
	++$checks;
	if ( ! $ok ) {
		++$fails;
	}
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $label . "\n";
}

// Every msgid in the template, joined across continuation lines.
$pot = file_get_contents( $root . '/languages/manny-wenas-seo.pot' );
preg_match_all( '/^msgid ((?:"(?:[^"\\\\]|\\\\.)*"\s*)+)/m', $pot, $m );
$msgids = array();
foreach ( $m[1] as $raw ) {
	preg_match_all( '/"((?:[^"\\\\]|\\\\.)*)"/', $raw, $parts );
	$msgids[] = stripcslashes( implode( '', $parts[1] ) );
}
hive_check( count( $msgids ) > 300, 'template read (' . count( $msgids ) . ' strings)' );

// Where the interface may still say "cornerstone": the explanation next to the checkbox, and the importer,
// which names the Yoast and Rank Math features it imports.
$allowed = array(
	'Your central articles, also known as cornerstone content. Listed first in llms.txt.',
	'Yoast and Rank Math imports support titles with compatible tokens, literal descriptions, primary focus phrases, explicit noindex/nofollow flags, and Yoast cornerstone and Rank Math pillar flags as Hive content. Other fields are reported as unsupported. Source metadata must still exist; the source plugin may be inactive. Existing native records are preserved unless you check "Overwrite". Historical imports are not repaired. Import from All in One SEO, SEOPress and The SEO Framework is switched off.',
);
$left = array();
foreach ( $msgids as $id ) {
	if ( false !== stripos( $id, 'cornerstone' ) && ! in_array( $id, $allowed, true ) ) {
		$left[] = $id;
	}
}
hive_check( array() === $left, 'no other interface string says cornerstone' . ( $left ? ': ' . implode( ' | ', $left ) : '' ) );
foreach ( $allowed as $id ) {
	hive_check( in_array( $id, $msgids, true ), 'allowed string exists: ' . substr( $id, 0, 50 ) );
}
foreach ( array( 'Hive content', 'Hive', 'Not Hive content', 'Filter by Hive content', 'Only Hive content', 'Built whenever /llms.txt is requested. Hive content is listed first.' ) as $id ) {
	hive_check( in_array( $id, $msgids, true ), "label present: $id" );
}
hive_check( ! preg_grep( '/anchor post/i', $msgids ), 'the old name Anchor post is gone' );

// Editor scripts: no hard-coded visible text with the old name (keys and property names may keep it).
foreach ( glob( $root . '/assets/js/*.js' ) as $file ) {
	$js = file_get_contents( $file );
	preg_match_all( '/([\'"])((?:(?!\1).)*?ornerstone(?:(?!\1).)*?)\1/', $js, $lit );
	$visible = array_filter( $lit[2], static function ( $s ) {
		return (bool) preg_match( '/\s/', $s ) || (bool) preg_match( '/^[A-Z]/', $s );
	} );
	hive_check( array() === $visible, basename( $file ) . ': no visible cornerstone text' );
}
$block = file_get_contents( $root . '/assets/js/companion-block.js' );
hive_check( false !== strpos( $block, "help: 'cornerstone' === key ? t.cornerstoneHelp : undefined" ), 'the Hive checkbox shows its explanation' );

// Code and data keep their names.
$companion = file_get_contents( $root . '/includes/class-mwseo-companion.php' );
hive_check( false !== strpos( $companion, "'cornerstoneHelp' =>" ) && false !== strpos( $companion, "'cornerstone'    => __( 'Hive content'" ), 'editor string keys unchanged, labels renamed' );
$meta = file_get_contents( $root . '/includes/class-mwseo-meta.php' );
hive_check( false !== strpos( $meta, '_mwseo_cornerstone' ), 'meta key _mwseo_cornerstone unchanged' );
hive_check( false !== strpos( $meta, '_yoast_wpseo_is_cornerstone' ) && false !== strpos( $meta, 'rank_math_pillar_content' ), 'Yoast and Rank Math keys still read' );
$abilities = file_get_contents( $root . '/includes/class-mwseo-abilities.php' );
hive_check( (bool) preg_match( "/'cornerstone'\s*=>/", $abilities ), 'abilities still return the cornerstone field' );

// Readme: findable under the common names.
$readme = file_get_contents( $root . '/readme.txt' );
hive_check( false !== strpos( $readme, '= What is Hive content? =' ), 'readme FAQ entry' );
hive_check( substr_count( $readme, 'Hive content (also known as cornerstone or pillar content)' ) >= 1, 'readme names cornerstone and pillar content' );

echo "$checks checks, $fails failures\n";
exit( $fails ? 1 : 0 );
