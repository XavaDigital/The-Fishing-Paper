<?php
/**
 * The endpoint the page script sends counts to: POST /wp-json/tfp/v1/hit
 *
 * Body: {"p": <post id>, "e": [["v"], ["a", <ad id>], ["c", <ad id or 0>, "<url>"]]}
 *
 * It is public, so it only accepts what a real page could send: a published
 * post id, ids of real ads, http(s)/mailto/tel addresses, at most 40 events a
 * request and 240 a minute from one address. Known bots and crawlers are
 * ignored. No IP address, cookie or visitor id is stored.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const TFP_INS_MAX_EVENTS     = 40;
const TFP_INS_RATE_PER_MIN   = 240;
const TFP_INS_BOT_UA_PATTERN = '/bot|crawl|spider|slurp|scrap|facebookexternalhit|embedly|preview|headless|phantom|lighthouse|pagespeed|pingdom|uptime|monitor|python|curl|wget|httpclient|okhttp|java\/|go-http|axios|node-fetch|libwww|scan/i';

add_action( 'rest_api_init', function () {
	register_rest_route(
		'tfp/v1',
		'/hit',
		array(
			'methods'             => 'POST',
			'callback'            => 'tfp_ins_collect',
			'permission_callback' => '__return_true',
		)
	);
} );

function tfp_ins_client_ip() {
	foreach ( array( 'HTTP_CF_CONNECTING_IP', 'REMOTE_ADDR' ) as $key ) {
		if ( ! empty( $_SERVER[ $key ] ) ) {
			return sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
		}
	}
	return '';
}

function tfp_ins_is_bot() {
	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : '';
	return '' === $ua || (bool) preg_match( TFP_INS_BOT_UA_PATTERN, $ua );
}

/**
 * Counts events from one address per minute; true when over the limit.
 */
function tfp_ins_over_rate_limit( $events ) {
	$key   = 'tfp_ins_rl_' . md5( tfp_ins_client_ip() . '|' . gmdate( 'YmdHi' ) );
	$count = (int) get_transient( $key ) + $events;
	set_transient( $key, $count, 2 * MINUTE_IN_SECONDS );
	return $count > TFP_INS_RATE_PER_MIN;
}

/**
 * Keeps http(s), mailto and tel addresses, without the #fragment.
 */
function tfp_ins_clean_url( $url ) {
	$url = trim( (string) $url );
	if ( ! preg_match( '/^(https?:|mailto:|tel:)/i', $url ) || strlen( $url ) > 2000 ) {
		return '';
	}
	$url = preg_replace( '/#.*$/', '', $url );
	return esc_url_raw( $url, array( 'http', 'https', 'mailto', 'tel' ) );
}

function tfp_ins_collect( WP_REST_Request $request ) {
	$done = new WP_REST_Response( null, 204 );

	$data = json_decode( $request->get_body(), true );
	if ( ! is_array( $data ) || empty( $data['e'] ) || ! is_array( $data['e'] ) || tfp_ins_is_bot() ) {
		return $done;
	}

	$events = array_slice( $data['e'], 0, TFP_INS_MAX_EVENTS );
	if ( tfp_ins_over_rate_limit( count( $events ) ) ) {
		return $done;
	}

	$page_id = isset( $data['p'] ) ? absint( $data['p'] ) : 0;
	if ( $page_id && 'publish' !== get_post_status( $page_id ) ) {
		$page_id = 0;
	}

	$day       = wp_date( 'Y-m-d' );
	$ad_ok     = array();
	$page_seen = false;

	foreach ( $events as $event ) {
		if ( ! is_array( $event ) || ! isset( $event[0] ) ) {
			continue;
		}
		$type = (string) $event[0];

		if ( 'v' === $type ) {
			if ( $page_id && ! $page_seen ) {
				tfp_ins_record( $day, TFP_INS_PAGE_VIEW, $page_id, 0, 0 );
				$page_seen = true;
			}
			continue;
		}

		$ad_id = isset( $event[1] ) ? absint( $event[1] ) : 0;
		if ( $ad_id ) {
			if ( ! isset( $ad_ok[ $ad_id ] ) ) {
				$ad_ok[ $ad_id ] = TFP_INS_AD === get_post_type( $ad_id );
			}
			if ( ! $ad_ok[ $ad_id ] ) {
				$ad_id = 0;
			}
		}

		if ( 'a' === $type && $ad_id ) {
			tfp_ins_record( $day, TFP_INS_AD_VIEW, $page_id, $ad_id, 0 );
		} elseif ( 'c' === $type ) {
			$url = tfp_ins_clean_url( $event[2] ?? '' );
			if ( '' !== $url ) {
				tfp_ins_record( $day, TFP_INS_CLICK, $page_id, $ad_id, tfp_ins_link_id( $url ) );
			}
		}
	}

	return $done;
}
