<?php
/**
 * Front-end script and styles.
 *
 * The page's post id is printed into the page; everything else happens in
 * the browser, so pages cached by Cloudflare or Varnish still count every
 * visit. Staff (anyone who can edit posts) are not counted.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function tfp_ins_should_track() {
	return ! is_admin() && ! is_preview() && ! is_customize_preview() && ! current_user_can( 'edit_posts' );
}

function tfp_ins_enqueue_front() {
	if ( wp_style_is( 'tfp-insights', 'enqueued' ) ) {
		return;
	}
	wp_enqueue_style( 'tfp-insights', TFP_INS_URL . 'assets/ads.css', array(), TFP_INS_VERSION );
	wp_enqueue_script( 'tfp-insights', TFP_INS_URL . 'assets/tracker.js', array(), TFP_INS_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );
}

add_action( 'wp_enqueue_scripts', function () {
	tfp_ins_enqueue_front();

	$page = 0;
	if ( is_singular() ) {
		$page = (int) get_queried_object_id();
	} elseif ( is_front_page() && 'page' === get_option( 'show_on_front' ) ) {
		$page = (int) get_option( 'page_on_front' );
	}

	wp_add_inline_script(
		'tfp-insights',
		'window.tfpInsights=' . wp_json_encode(
			array(
				'endpoint' => rest_url( 'tfp/v1/hit' ),
				'page'     => $page,
				'track'    => tfp_ins_should_track(),
			)
		) . ';',
		'before'
	);
} );
