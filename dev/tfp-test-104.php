<?php
// Local test site only. Checks 1.0.4, then puts everything back.
global $wpdb;
$ok   = function ( $cond, $label ) { echo ( $cond ? 'PASS ' : 'FAIL ' ) . $label . "\n"; };
$made = array();
$terms_made = array();

// Remember every ad's status, to restore at the end.
$before = $wpdb->get_results( "SELECT ID, post_status FROM {$wpdb->posts} WHERE post_type='tfp_ad'", OBJECT_K );
wp_set_current_user( 1 );

$rotation   = tfp_ins_rotation_ads();
$posts_only = get_posts( array( 'post_type' => 'tfp_ad', 'post_status' => array( 'publish', 'tfp_archived' ), 'numberposts' => 1, 'fields' => 'ids', 'tax_query' => array( array( 'taxonomy' => 'tfp_ad_group', 'operator' => 'NOT EXISTS' ) ) ) );
$po         = $posts_only[0];
$po_status  = get_post_status( $po );
echo 'rotation ads: ' . count( $rotation ) . ", posts-only example: {$po} ({$po_status})\n";
$A = array_slice( $rotation, 0, 3 );
$B = array_slice( $rotation, 3, 4 );
$active = function () { return array_values( array_filter( tfp_ins_rotation_ads(), function ( $id ) { return 'publish' === get_post_status( $id ); } ) ); };
$same   = function ( $x, $y ) { sort( $x ); sort( $y ); return $x == $y; };

// Issues: I1 published (older), I2 draft (newer, next month).
$i1 = wp_insert_post( array( 'post_type' => 'issues', 'post_title' => 'TFP Test Issue 1', 'post_status' => 'publish', 'post_date' => gmdate( 'Y-m-d H:i:s', time() + 3600 ), 'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ) );
$made[] = $i1;
$ok( tfp_ins_live_issue() === $i1, 'the newest published issue is the live issue' );

$r = tfp_ins_save_issue_list( $i1, $A );
$ok( null !== $r && $same( $active(), $A ), 'saving the live issue\'s list shows exactly its ads now' );
$ok( get_post_status( $po ) === $po_status, 'an ad in no group (posts only) is left alone' );

$i2 = wp_insert_post( array( 'post_type' => 'issues', 'post_title' => 'TFP Test Issue 2', 'post_status' => 'draft' ) );
$made[] = $i2;
list( $start, $from ) = tfp_ins_issue_starting_list( $i2 );
$ok( $from === $i1 && $same( $start, $A ), 'a new issue starts with the previous issue\'s ads ticked' );
$r = tfp_ins_save_issue_list( $i2, $B );
$ok( null === $r && $same( $active(), $A ), 'saving the next (draft) issue\'s list changes nothing on the site' );

// Publish I2 with nobody logged in (as when a scheduled issue goes live).
wp_set_current_user( 0 );
sleep( 1 );
wp_update_post( array( 'ID' => $i2, 'post_status' => 'publish' ) );
wp_set_current_user( 1 );
$ok( tfp_ins_live_issue() === $i2 && $same( $active(), $B ), 'publishing the new issue switches every position to its ads (even with nobody logged in)' );
$ok( get_post_status( $po ) === $po_status, 'the posts-only ad is still left alone' );

wp_update_post( array( 'ID' => $i2, 'post_status' => 'draft' ) );
$ok( tfp_ins_live_issue() === $i1 && $same( $active(), $A ), 'setting the new issue back to draft brings back the previous issue\'s ads' );

// An issue published with no list leaves the ads as they are.
$i3 = wp_insert_post( array( 'post_type' => 'issues', 'post_title' => 'TFP Test Issue 3', 'post_status' => 'draft' ) );
$made[] = $i3;
sleep( 1 );
wp_update_post( array( 'ID' => $i3, 'post_status' => 'publish' ) );
$ok( tfp_ins_live_issue() === $i3 && $same( $active(), $A ), 'publishing an issue nobody set ads for leaves the ads as they are' );

// JetEngine relation picker: drafts listed and labelled.
$st = apply_filters( 'jet-engine/relations/types/posts/get-items/post-statuses', array( 'publish' ), 'issues', null );
$ok( in_array( 'draft', $st, true ) && in_array( 'publish', $st, true ), 'JetEngine picker lists draft issues too' );
$items = apply_filters( 'jet-engine/relations/types/posts/get-items', array( array( 'value' => $i2, 'label' => 'TFP Test Issue 2' ) ), 'issues' );
$ok( 'TFP Test Issue 2 (draft)' === $items[0]['label'], 'and marks them "(draft)"' );
$ok( array( 'publish' ) === apply_filters( 'jet-engine/relations/types/posts/get-items/post-statuses', array( 'publish' ), 'stockists', null ), 'other post types are unchanged' );

// Sponsor set in the block.
$adv  = get_terms( array( 'taxonomy' => 'tfp_advertiser', 'hide_empty' => false, 'number' => 2, 'fields' => 'ids' ) );
$ad   = (int) $A[0];
$ad_adv = wp_get_object_terms( $ad, 'tfp_advertiser', array( 'fields' => 'ids' ) );
$p1 = wp_insert_post( array( 'post_title' => 'TFP 104 sponsor only', 'post_status' => 'draft', 'post_content' => '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->' . "\n\n" . '<!-- wp:tfp/ad {"sponsor":' . $adv[0] . '} /-->' ) );
$p2 = wp_insert_post( array( 'post_title' => 'TFP 104 editorial', 'post_status' => 'draft', 'post_content' => '<!-- wp:tfp/ad {"none":true} /-->' ) );
$p3 = wp_insert_post( array( 'post_title' => 'TFP 104 with ad', 'post_status' => 'draft', 'post_content' => '<!-- wp:tfp/ad {"id":' . $ad . ',"align":"center"} /-->' ) );
$p4 = wp_insert_post( array( 'post_title' => 'TFP 104 no block', 'post_status' => 'draft', 'post_content' => 'x', 'tax_input' => array( 'tfp_advertiser' => array( $adv[1] ) ) ) );
wp_set_object_terms( $p4, array( $adv[1] ), 'tfp_advertiser' );
wp_update_post( array( 'ID' => $p4, 'post_content' => 'y' ) );
$made = array_merge( $made, array( $p1, $p2, $p3, $p4 ) );
$terms = function ( $id ) { return wp_get_object_terms( $id, 'tfp_advertiser', array( 'fields' => 'ids' ) ); };
$ok( $terms( $p1 ) == array( $adv[0] ), 'sponsor-only block: the post is credited to the chosen sponsor' );
$ok( array() == $terms( $p2 ), 'No sponsor block: the post has no sponsor' );
$ok( $same( $terms( $p3 ), $ad_adv ), "ad block: the post's sponsor is the ad's advertiser" );
$ok( $terms( $p4 ) == array( $adv[1] ), 'a post without the block keeps whatever sponsor it had' );
$ok( '' === trim( do_blocks( get_post_field( 'post_content', $p1 ) ) ) || false === strpos( do_blocks( get_post_field( 'post_content', $p1 ) ), 'tfp-ad' ), 'sponsor-only block shows nothing to readers' );
$ok( false === apply_filters( 'quick_edit_show_taxonomy', true, 'tfp_advertiser', 'post' ), 'Quick Edit does not offer the sponsor' );

// Report lists every sponsored post, even with no views in the range.
$view  = tfp_ins_build_view( 'advertiser', $adv[0], '2000-01-01', '2000-01-31' );
$table = current( array_filter( $view['tables'], function ( $t ) { return 'Your sponsored posts' === $t['title']; } ) );
wp_update_post( array( 'ID' => $p1, 'post_status' => 'publish' ) );
$view  = tfp_ins_build_view( 'advertiser', $adv[0], '2000-01-01', '2000-01-31' );
$table = current( array_filter( $view['tables'], function ( $t ) { return 'Your sponsored posts' === $t['title']; } ) );
$ok( $table && in_array( 'TFP 104 sponsor only', array_map( function ( $r ) { return $r[0]['text']; }, $table['rows'] ), true ), 'the report lists every sponsored post, even one with no views in the period' );

// The block's REST calls: a new advertiser with a web address, and a new ad.
$req = new WP_REST_Request( 'POST', '/wp/v2/tfp_advertiser' );
$req->set_body_params( array( 'name' => 'TFP 104 Test Advertiser', 'meta' => array( 'tfp_domains' => 'https://www.Example-Test.co.nz/' ) ) );
$res = rest_do_request( $req );
$new_adv = 201 === $res->get_status() ? (int) $res->get_data()['id'] : 0;
if ( $new_adv ) { $terms_made[] = $new_adv; }
$ok( $new_adv && 'example-test.co.nz' === get_term_meta( $new_adv, 'tfp_domains', true ), 'block can add an advertiser with its web address (' . $res->get_status() . ')' );
$img = (int) get_post_thumbnail_id( $ad );
$req = new WP_REST_Request( 'POST', '/wp/v2/tfp-ads' );
$req->set_body_params( array( 'title' => 'TFP 104 post – Test', 'status' => 'publish', 'featured_media' => $img, 'tfp_url' => 'https://example-test.co.nz/offer', 'tfp_advertiser' => array( $new_adv ) ) );
$res = rest_do_request( $req );
$new_ad = 201 === $res->get_status() ? (int) $res->get_data()['id'] : 0;
if ( $new_ad ) { $made[] = $new_ad; }
$ok( $new_ad && 'https://example-test.co.nz/offer' === tfp_ins_ad_url( $new_ad ) && $img === (int) get_post_thumbnail_id( $new_ad ) && $terms( $new_ad ) == array( $new_adv ), 'block can create an ad with image, link and advertiser (' . $res->get_status() . ')' );
$ok( ! in_array( $new_ad, tfp_ins_rotation_ads(), true ), 'an ad made in a post is in no group (posts only)' );
$req = new WP_REST_Request( 'POST', '/wp/v2/tfp-ads' );
$req->set_body_params( array( 'title' => 'TFP 104 auto advertiser', 'status' => 'publish', 'featured_media' => $img, 'tfp_url' => 'https://www.example-test.co.nz/x' ) );
$res = rest_do_request( $req );
$auto = 201 === $res->get_status() ? (int) $res->get_data()['id'] : 0;
if ( $auto ) { $made[] = $auto; }
$ok( $auto && $terms( $auto ) == array( $new_adv ), 'an ad made with a link and no advertiser gets the advertiser of that web address' );

// Put everything back.
foreach ( $made as $id ) {
	wp_delete_post( $id, true );
}
foreach ( $terms_made as $t ) {
	wp_delete_term( $t, 'tfp_advertiser' );
}
foreach ( $before as $id => $row ) {
	$wpdb->update( $wpdb->posts, array( 'post_status' => $row->post_status ), array( 'ID' => $id ) );
	clean_post_cache( $id );
}
delete_option( 'tfp_ins_issue_saved' );
$changed = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE post_type='tfp_ad'" ) - count( $before );
echo 'restored ad statuses; ads added and not removed: ' . $changed . "\n";
