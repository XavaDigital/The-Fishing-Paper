<?php
// Local test site only. Checks 1.0.6 (Ad / sponsor block size), then puts everything back.
global $wpdb;
$ok   = function ( $cond, $label ) { echo ( $cond ? 'PASS ' : 'FAIL ' ) . $label . "\n"; };
$made = array();
wp_set_current_user( 1 );

// Ads by their AdSanity width.
$map    = get_option( 'tfp_ins_adsanity_map', array() );
$widths = array();
foreach ( $wpdb->get_results( "SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type = 'ads' AND m.meta_key = '_size'", ARRAY_A ) as $r ) {
	$ad = (int) ( $map[ (int) $r['post_id'] ] ?? 0 );
	if ( $ad && get_post_thumbnail_id( $ad ) && preg_match( '/^(\d+)x/', $r['meta_value'], $m ) ) {
		$widths[ (int) $m[1] ][] = $ad;
	}
}
$wide   = $widths[1160][0];
$usual  = $widths[430][0];
$narrow = $widths[355][0];
$plain  = wp_insert_post( array( 'post_type' => 'tfp_ad', 'post_title' => 'T106 new ad', 'post_status' => 'publish' ) );
set_post_thumbnail( $plain, get_post_thumbnail_id( $usual ) );
$made[] = $plain;

// Rendering.
$html = do_blocks( '<!-- wp:tfp/ad {"id":' . $usual . '} /-->' );
$ok( false !== strpos( $html, 'style="max-width:min(100%,430px)"' ), 'a block with no size shows at most 430px wide (Medium)' );
$ok( false !== strpos( $html, '(max-width: 430px) 100vw, 430px' ), 'and tells the browser so, so it can fetch a smaller copy' );
$html = do_blocks( '<!-- wp:tfp/ad {"id":' . $usual . ',"width":600} /-->' );
$ok( false !== strpos( $html, 'max-width:min(100%,600px)' ), 'Large shows at most 600px' );
$html = do_blocks( '<!-- wp:tfp/ad {"id":' . $usual . ',"width":0} /-->' );
$ok( false === strpos( $html, 'style=' ) && false !== strpos( $html, '(max-width: 800px) 100vw, 800px' ), 'Full width has no limit (the article column, 800px)' );
$live = 0;
foreach ( tfp_ins_rotation_ads() as $id ) {
	if ( tfp_ins_ad_is_live( $id ) && get_post_thumbnail_id( $id ) ) {
		$live = $id;
		break;
	}
}
$html = tfp_ins_render_ad( $live ); // outside posts only active ads show
$ok( false !== strpos( $html, '<img' ) && false === strpos( $html, 'style=' ) && false === strpos( $html, '(max-width: 800px)' ), 'ads outside posts (shortcode, groups, widget) are unchanged' );
$html = do_blocks( '<!-- wp:tfp/ad {"sponsor":1} /--><!-- wp:tfp/ad {"none":true} /-->' );
$ok( '' === trim( $html ), 'sponsor-only and No sponsor blocks still show nothing' );

// The editor's preview accepts the size.
$req = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/tfp/ad' );
$req->set_param( 'context', 'edit' );
$req->set_param( 'attributes', array( 'id' => $usual, 'width' => 300 ) );
$res = rest_do_request( $req );
$ok( 200 === $res->get_status() && false !== strpos( $res->get_data()['rendered'], 'min(100%,300px)' ), 'the editor preview shows the chosen size (Small)' );

// Publishing keeps the size while fixing the image.
$p = wp_insert_post( array( 'post_type' => 'post', 'post_title' => 'T106 draft', 'post_status' => 'draft', 'post_content' => '<!-- wp:tfp/ad {"id":' . $usual . ',"width":300} /-->' ) );
$made[] = $p;
wp_update_post( array( 'ID' => $p, 'post_status' => 'publish' ) );
$c = get_post_field( 'post_content', $p );
$ok( false !== strpos( $c, '"width":300' ) && false !== strpos( $c, '"image":' ), 'publishing fixes the image and keeps the size' );

// ad-sizes on a post like a converted one.
$q = wp_insert_post( array(
	'post_type'    => 'post',
	'post_title'   => 'T106 converted',
	'post_status'  => 'publish',
	'post_content' => implode( "\n", array(
		'<!-- wp:tfp/ad {"id":' . $wide . ',"align":"center"} /-->',
		'<!-- wp:tfp/ad {"id":' . $usual . ',"align":"center"} /-->',
		'<!-- wp:tfp/ad {"id":' . $narrow . ',"align":"center"} /-->',
		'<!-- wp:tfp/ad {"id":' . $plain . ',"align":"center"} /-->',
		'<!-- wp:tfp/ad {"id":' . $wide . ',"width":600} /-->',
	) ),
) );
$made[] = $q;
$before = get_post_field( 'post_content', $q );
$out    = WP_CLI::runcommand( 'tfp-insights ad-sizes', array( 'return' => true, 'launch' => false ) );
clean_post_cache( $q );
$blocks = array();
preg_match_all( '#<!-- wp:tfp/ad (\{.*?\}) /-->#', get_post_field( 'post_content', $q ), $mm );
foreach ( $mm[1] as $j ) {
	$blocks[] = json_decode( $j, true );
}
$ok( isset( $blocks[0]['width'] ) && 0 === $blocks[0]['width'], 'AdSanity 1160 wide -> full width (as AdSanity showed it in the 800px column)' );
$ok( ! isset( $blocks[1]['width'] ), 'AdSanity 430x400 -> left at the default (430px)' );
$ok( isset( $blocks[2]['width'] ) && 355 === $blocks[2]['width'], 'AdSanity 355x500 -> 355px' );
$ok( ! isset( $blocks[3]['width'] ), 'an ad made since (no AdSanity size) -> the default' );
$ok( 600 === $blocks[4]['width'], 'a size chosen in the editor is kept' );
$again = WP_CLI::runcommand( 'tfp-insights ad-sizes --dry-run', array( 'return' => true, 'launch' => false ) );
$ok( false !== strpos( $again, 'Would change 0 of' ), 'running it again changes nothing' );
WP_CLI::runcommand( 'tfp-insights ad-sizes --undo', array( 'return' => true, 'launch' => false ) );
clean_post_cache( $q );
$ok( get_post_field( 'post_content', $q ) === $before && ! $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_tfp_pre_sizes_content'" ), '--undo puts the content back' );
echo '  (command said: ' . trim( preg_replace( '/\s+/', ' ', $out ) ) . ")\n";

// Put everything back.
foreach ( $made as $id ) {
	wp_delete_post( $id, true );
}
tfp_ins_forget_placements();
echo "put back\n";
