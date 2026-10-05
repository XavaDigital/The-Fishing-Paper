<?php
// Local test site only. Checks 1.0.5 (an ad's Issue), then puts everything back.
global $wpdb;
$ok      = function ( $cond, $label ) { echo ( $cond ? 'PASS ' : 'FAIL ' ) . $label . "\n"; };
$made    = array();
$before  = $wpdb->get_results( "SELECT ID, post_status FROM {$wpdb->posts} WHERE post_type='tfp_ad'", OBJECT_K );
$active  = function () { return array_values( array_filter( tfp_ins_rotation_ads(), function ( $id ) { return 'publish' === get_post_status( $id ); } ) ); };
$same    = function ( $x, $y ) { sort( $x ); sort( $y ); return $x == $y; };
wp_set_current_user( 1 );

$img   = (int) get_post_thumbnail_id( tfp_ins_rotation_ads()[0] );
$group = get_term_by( 'slug', 'directory', 'tfp_ad_group' );
$new_ad = function ( $title, $with_group = true ) use ( $img, $group, &$made ) {
	$id = wp_insert_post( array( 'post_type' => 'tfp_ad', 'post_title' => $title, 'post_status' => 'publish' ) );
	set_post_thumbnail( $id, $img );
	if ( $with_group ) {
		wp_set_object_terms( $id, array( $group->term_id ), 'tfp_ad_group' );
	}
	$made[] = $id;
	return $id;
};

// I1 live with a list (the ads showing now); I2 next issue, draft, no list yet.
$i1 = wp_insert_post( array( 'post_type' => 'issues', 'post_title' => 'T105 Issue 1', 'post_status' => 'publish' ) );
$made[] = $i1;
$showing = $active();
tfp_ins_save_issue_list( $i1, $showing );
sleep( 1 );
$i2 = wp_insert_post( array( 'post_type' => 'issues', 'post_title' => 'T105 Issue 2', 'post_status' => 'draft' ) );
$made[] = $i2;
$choices = wp_list_pluck( tfp_ins_issue_choices(), 'ID' );
$ok( array( $i2, $i1 ) == array_slice( array_map( 'intval', $choices ), 0, 2 ) && count( $choices ) === 2, 'Issue choices: the next issue first, then the live one (no older issues)' );

// A new directory ad for the next issue.
$a = $new_ad( 'T105 next-issue ad' );
$r = tfp_ins_ad_join_issue( $a, $i2 );
$ok( 'waiting' === $r && 'tfp_archived' === get_post_status( $a ), 'a new ad for the next issue is kept hidden' );
$ok( $same( tfp_ins_issue_list( $i2 ), array_merge( $showing, array( $a ) ) ), "the next issue's list = the live issue's ads + the new ad (nobody's ads dropped)" );
$ok( $same( tfp_ins_issue_list( $i1 ), $showing ) && $same( $active(), $showing ), 'the live issue and the site are unchanged' );
$ok( array( $i2 ) == wp_list_pluck( tfp_ins_ad_issues( $a ), 'ID' ), "the ad's screen shows it is in the next issue" );

// Publish the next issue: the new ad appears with the rest.
sleep( 1 );
wp_update_post( array( 'ID' => $i2, 'post_status' => 'publish' ) );
$ok( 'publish' === get_post_status( $a ) && $same( $active(), array_merge( $showing, array( $a ) ) ), 'publishing that issue shows the new ad along with the others' );
wp_update_post( array( 'ID' => $i2, 'post_status' => 'draft' ) );
$ok( 'tfp_archived' === get_post_status( $a ) && $same( $active(), $showing ), 'setting it back to draft hides the new ad again' );

// A new ad for the live issue shows straight away, and joins the next issue's saved list too.
$b = $new_ad( 'T105 live-issue ad' );
$r = tfp_ins_ad_join_issue( $b, $i1 );
$ok( 'live' === $r && 'publish' === get_post_status( $b ), 'a new ad for the live issue shows straight away' );
$ok( in_array( $b, tfp_ins_issue_list( $i1 ), true ) && in_array( $b, tfp_ins_issue_list( $i2 ), true ), 'and is added to the next issue\'s saved list as well' );

// An ad in no group is not part of any issue.
$c = $new_ad( 'T105 posts-only ad', false );
$ok( '' === tfp_ins_ad_join_issue( $c, $i2 ) && 'publish' === get_post_status( $c ), 'an ad in no group is left alone' );

// The ad screen's save, as the form sends it (once per request).
$_POST = array(
	'tfp_ins_ad_nonce' => wp_create_nonce( 'tfp_ins_ad_save' ),
	'tfp_url'          => 'https://example-test.co.nz/',
	'tfp_new_tab'      => '1',
	'tfp_start'        => '',
	'tfp_end'          => '',
	'tfp_issue'        => (string) $i2,
);
$d = wp_insert_post( array( 'post_type' => 'tfp_ad', 'post_title' => 'T105 form ad', 'post_status' => 'publish', 'tax_input' => array( 'tfp_ad_group' => array( $group->term_id ) ) ) );
$made[] = $d;
$notice = get_transient( 'tfp_ins_ad_notice_1' );
$ok( 'tfp_archived' === get_post_status( $d ) && in_array( $d, tfp_ins_issue_list( $i2 ), true ), 'saving the ad screen with Issue = next issue: in its list, hidden for now' );
$ok( $notice && false !== strpos( $notice, 'stays hidden until T105 Issue 2 is published' ), 'and the screen says so: "' . $notice . '"' );
$_POST = array();
delete_transient( 'tfp_ins_ad_notice_1' );

// Put everything back.
foreach ( $made as $id ) {
	wp_delete_post( $id, true );
}
foreach ( $before as $id => $row ) {
	$wpdb->update( $wpdb->posts, array( 'post_status' => $row->post_status ), array( 'ID' => $id ) );
	clean_post_cache( $id );
}
delete_option( 'tfp_ins_issue_saved' );
echo 'put back; ads now: ' . $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='tfp_ad'" ) . ' (was ' . count( $before ) . ")\n";
