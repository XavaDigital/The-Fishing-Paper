<?php
/**
 * Ad markup, shortcodes, and the stand-in for AdSanity's block, shortcode and ad addresses (/ads/<name>/).
 *
 * Ad links are ordinary links straight to the advertiser. The click is
 * recorded by the page script (tracker.js), not by a redirect, so removing or
 * archiving an ad never breaks a link on an old page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Markup for one ad, or '' when it is not showing.
 *
 * An ad placed in a post (the Ad block) shows there for good: archived or not, whatever
 * its dates, with the image the post was published with. Everywhere else (groups,
 * listings, templates) an ad shows only while it is active and inside its dates.
 *
 * @param int   $ad_id Ad post id.
 * @param array $args  align: left|center|right|''; class: extra classes;
 *                     placed: true for an ad placed in a post; image: that post's image (attachment id, 0 = the ad's current image);
 *                     host: the post it is placed in (until that post is published it shows the ad's current image);
 *                     width: widest it shows, px (0 = as wide as where it sits).
 */
function tfp_ins_render_ad( $ad_id, $args = array() ) {
	$args = wp_parse_args(
		$args,
		array(
			'align'  => '',
			'class'  => '',
			'placed' => false,
			'image'  => 0,
			'host'   => 0,
			'width'  => 0,
		)
	);

	if ( $args['placed'] ) {
		$post = get_post( $ad_id );
		if ( ! $post || TFP_INS_AD !== $post->post_type || ! in_array( $post->post_status, array( 'publish', TFP_INS_ARCHIVE ), true ) ) {
			return '';
		}
		$image = (int) $args['image'];
		$host  = $args['host'] ? get_post_status( $args['host'] ) : 'publish';
		if ( ! in_array( $host, array( 'publish', 'private' ), true ) && ! tfp_ins_post_was_published( (int) $args['host'] ) ) {
			$image = 0;
		}
		if ( ! $image || ! wp_attachment_is_image( $image ) ) {
			$image = (int) get_post_thumbnail_id( $ad_id );
		}
	} else {
		$image = tfp_ins_ad_is_live( $ad_id ) ? (int) get_post_thumbnail_id( $ad_id ) : 0;
	}
	if ( ! $image ) {
		return '';
	}

	tfp_ins_enqueue_front();

	$width   = max( 0, (int) $args['width'] );
	$img_att = array(
		'class'   => 'tfp-ad__img',
		'alt'     => get_the_title( $ad_id ),
		'loading' => 'lazy',
	);
	// In a post the ad is at most the article's width, so the browser can fetch a smaller copy of the image.
	if ( $args['placed'] ) {
		$shown            = $width ? min( $width, tfp_ins_column_width() ) : tfp_ins_column_width();
		$img_att['sizes'] = sprintf( '(max-width: %1$dpx) 100vw, %1$dpx', $shown );
	}
	$img = wp_get_attachment_image( $image, 'full', false, $img_att );
	$url = tfp_ins_ad_url( $ad_id );
	if ( $url ) {
		$target = '0' === get_post_meta( $ad_id, '_tfp_new_tab', true ) ? '' : ' target="_blank"';
		$img    = '<a class="tfp-ad__link" href="' . esc_url( $url ) . '"' . $target . ' rel="sponsored noopener">' . $img . '</a>';
	}

	$classes = trim( 'tfp-ad ' . ( $args['align'] ? 'tfp-ad--' . sanitize_html_class( $args['align'] ) . ' ' : '' ) . $args['class'] );
	$style   = $width ? ' style="max-width:min(100%,' . $width . 'px)"' : '';
	return '<div class="' . esc_attr( $classes ) . '"' . $style . ' data-tfp-ad="' . (int) $ad_id . '">' . $img . '</div>';
}

/**
 * Width of the article column (px): the theme's content width, else 800 (The Fishing Paper's).
 */
function tfp_ins_column_width() {
	return ! empty( $GLOBALS['content_width'] ) ? (int) $GLOBALS['content_width'] : 800;
}

/**
 * Showing ads in a group, in the group's order (menu order, then newest).
 */
function tfp_ins_group_ads( $group, $limit = 0 ) {
	$term = is_numeric( $group ) ? get_term( (int) $group, TFP_INS_GROUP ) : get_term_by( 'slug', sanitize_title( $group ), TFP_INS_GROUP );
	if ( ! $term || is_wp_error( $term ) ) {
		return array();
	}
	$ids = get_posts(
		array(
			'post_type'      => TFP_INS_AD,
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'fields'         => 'ids',
			'orderby'        => array(
				'menu_order' => 'ASC',
				'date'       => 'DESC',
			),
			'tax_query'      => array(
				array(
					'taxonomy'         => TFP_INS_GROUP,
					'terms'            => array( $term->term_id ),
					'include_children' => false,
				),
			),
		)
	);
	$ids = array_values( array_filter( $ids, 'tfp_ins_ad_is_live' ) );
	return $limit > 0 ? array_slice( $ids, 0, $limit ) : $ids;
}

/**
 * Markup for a group of ads.
 *
 * display: stack  - every ad, one after another
 *          slider - one at a time, rotating every $interval seconds
 *          random - one ad, picked in the browser on each page load (works with page caching)
 */
function tfp_ins_render_group( $group, $display = 'slider', $interval = 6, $limit = 0, $align = '' ) {
	$ids = tfp_ins_group_ads( $group, $limit );
	if ( ! $ids ) {
		return '';
	}

	$items = array();
	foreach ( $ids as $i => $id ) {
		$items[] = tfp_ins_render_ad(
			$id,
			array(
				'class' => in_array( $display, array( 'slider', 'random' ), true ) && 0 === $i ? 'is-active' : '',
			)
		);
	}
	$items = implode( '', array_filter( $items ) );

	if ( 'stack' === $display || count( $ids ) < 2 ) {
		return '<div class="tfp-ad-stack' . ( $align ? ' tfp-ad--' . sanitize_html_class( $align ) : '' ) . '">' . $items . '</div>';
	}

	$seconds = 'random' === $display ? 0 : max( 2, (int) $interval );
	return '<div class="tfp-ad-rotator' . ( $align ? ' tfp-ad--' . sanitize_html_class( $align ) : '' ) . '" data-interval="' . esc_attr( $seconds ) . '">' . $items . '</div>';
}

add_shortcode( 'tfp_ad', function ( $atts ) {
	$atts = shortcode_atts(
		array(
			'id'    => 0,
			'align' => '',
		),
		$atts,
		'tfp_ad'
	);
	return tfp_ins_render_ad( absint( $atts['id'] ), array( 'align' => $atts['align'] ) );
} );

add_shortcode( 'tfp_ads', function ( $atts ) {
	$atts = shortcode_atts(
		array(
			'group'    => '',
			'display'  => 'slider',
			'interval' => 6,
			'limit'    => 0,
			'align'    => '',
		),
		$atts,
		'tfp_ads'
	);
	return tfp_ins_render_group( $atts['group'], $atts['display'], $atts['interval'], absint( $atts['limit'] ), $atts['align'] );
} );

/* ------------------------------------------------------------------ */
/* AdSanity stand-in                                                   */
/* ------------------------------------------------------------------ */

/**
 * The ad that replaced an AdSanity ad (set by `wp tfp-insights import-adsanity`).
 * 0 for AdSanity's per-post tracking ads, which are no longer needed.
 */
function tfp_ins_ad_for_adsanity( $adsanity_id ) {
	$map = get_option( 'tfp_ins_adsanity_map', array() );
	return isset( $map[ (int) $adsanity_id ] ) ? (int) $map[ (int) $adsanity_id ] : 0;
}

function tfp_ins_render_adsanity_ad( $adsanity_id, $align = '' ) {
	$ad = tfp_ins_ad_for_adsanity( $adsanity_id );
	return $ad ? tfp_ins_render_ad(
		$ad,
		array(
			'align'  => preg_replace( '/^align/', '', (string) $align ),
			'placed' => true,
		)
	) : '';
}

function tfp_ins_adsanity_active() {
	return function_exists( 'adsanity_show_ad' ) || class_exists( 'AdSanity' ) || defined( 'ADSANITY_VERSION' );
}

/**
 * Where AdSanity's address for an ad (/ads/<name>/) should go: [TFP ad id or 0, advertiser link or ''].
 */
function tfp_ins_adsanity_address( $name ) {
	global $wpdb;
	$adsanity_id = (int) $wpdb->get_var(
		$wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'ads' AND post_name = %s AND post_status <> 'trash' LIMIT 1", $name )
	);
	if ( ! $adsanity_id ) {
		return array( 0, '' );
	}
	$ad  = tfp_ins_ad_for_adsanity( $adsanity_id );
	$url = $ad ? tfp_ins_ad_url( $ad ) : '';
	if ( '' === $url ) {
		// The ad was deleted after the import: use AdSanity's own link.
		$url = trim( (string) get_post_meta( $adsanity_id, '_url', true ) );
	}
	return array( $ad, preg_match( '#^https?://#i', $url ) ? esc_url_raw( $url ) : '' );
}

/*
 * AdSanity gave every ad its own address, /ads/<name>/, which counted the click and went
 * on to the advertiser. Those addresses are in printed QR codes, emails and other sites,
 * so once AdSanity is off they keep working: the click is counted on the ad that replaced
 * it, and the reader goes on to the advertiser. 302, not 301, so browsers don't remember
 * it and every visit is counted.
 */
add_action( 'init', function () {
	if ( tfp_ins_adsanity_active() ) {
		return;
	}
	$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH );
	$base = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	if ( ! preg_match( '#^' . preg_quote( $base, '#' ) . '/ads/([^/]+)/?$#', $path, $m ) ) {
		return;
	}

	list( $ad, $url ) = tfp_ins_adsanity_address( sanitize_title( rawurldecode( $m[1] ) ) );
	if ( '' === $url ) {
		return; // Not an ad with a link: WordPress answers as usual.
	}
	if ( $ad && ! tfp_ins_is_bot() && ! current_user_can( 'edit_posts' ) && ! tfp_ins_over_rate_limit( 1 ) ) {
		tfp_ins_record( wp_date( 'Y-m-d' ), TFP_INS_CLICK, 0, $ad, tfp_ins_link_id( $url ) );
	}
	nocache_headers();
	wp_redirect( $url, 302, 'TFP Insights' ); // phpcs:ignore WordPress.Security.SafeRedirect -- the advertiser's site.
	exit;
}, 5 );

// Once AdSanity is deactivated, old posts keep their ads through these.
add_action( 'init', function () {
	if ( tfp_ins_adsanity_active() ) {
		return;
	}
	if ( ! shortcode_exists( 'adsanity' ) ) {
		add_shortcode( 'adsanity', function ( $atts ) {
			$atts = shortcode_atts(
				array(
					'id'    => 0,
					'align' => '',
				),
				$atts,
				'adsanity'
			);
			return tfp_ins_render_adsanity_ad( $atts['id'], $atts['align'] );
		} );
	}
	if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'adsanity/single-ad' ) ) {
		register_block_type(
			'adsanity/single-ad',
			array(
				'attributes'      => array(
					'post_id' => array( 'type' => 'number' ),
					'align'   => array( 'type' => 'string' ),
				),
				'render_callback' => function ( $attrs ) {
					return tfp_ins_render_adsanity_ad( $attrs['post_id'] ?? 0, $attrs['align'] ?? '' );
				},
			)
		);
	}
}, 20 );
