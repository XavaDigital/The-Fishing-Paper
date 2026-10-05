<?php
/**
 * Report queries. Dates are Y-m-d in the site's timezone, both ends included.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function tfp_ins_sum( $event, $alias ) {
	return sprintf( 'SUM(CASE WHEN s.event = %d THEN s.hits ELSE 0 END) AS %s', (int) $event, $alias );
}

function tfp_ins_id_list( $ids ) {
	$ids = array_filter( array_map( 'absint', (array) $ids ) );
	return $ids ? implode( ',', $ids ) : '0';
}

/**
 * Posts and pages with views and clicks, most viewed first.
 */
function tfp_ins_page_totals( $from, $to, $limit = 200 ) {
	global $wpdb;
	$s = tfp_ins_table( 'stats' );
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT s.page_id, ' . tfp_ins_sum( TFP_INS_PAGE_VIEW, 'views' ) . ', ' . tfp_ins_sum( TFP_INS_AD_VIEW, 'ad_views' ) . ', ' . tfp_ins_sum( TFP_INS_CLICK, 'clicks' ) . "
			FROM {$s} s WHERE s.day BETWEEN %s AND %s AND s.page_id > 0
			GROUP BY s.page_id ORDER BY views DESC, clicks DESC LIMIT %d",
			$from,
			$to,
			$limit
		),
		ARRAY_A
	);
	return $rows ? $rows : array();
}

/**
 * Every link clicked on one page, most clicked first.
 */
function tfp_ins_page_links( $page_id, $from, $to ) {
	global $wpdb;
	$s = tfp_ins_table( 'stats' );
	$l = tfp_ins_table( 'links' );
	return $wpdb->get_results(
		$wpdb->prepare(
			"SELECT l.url, s.ad_id, SUM(s.hits) AS clicks
			FROM {$s} s JOIN {$l} l ON l.id = s.link_id
			WHERE s.event = %d AND s.page_id = %d AND s.day BETWEEN %s AND %s
			GROUP BY s.link_id, s.ad_id ORDER BY clicks DESC",
			TFP_INS_CLICK,
			$page_id,
			$from,
			$to
		),
		ARRAY_A
	);
}

/**
 * Ads shown on one page, with views and clicks there.
 */
function tfp_ins_page_ads( $page_id, $from, $to ) {
	global $wpdb;
	$s = tfp_ins_table( 'stats' );
	return $wpdb->get_results(
		$wpdb->prepare(
			'SELECT s.ad_id, ' . tfp_ins_sum( TFP_INS_AD_VIEW, 'views' ) . ', ' . tfp_ins_sum( TFP_INS_CLICK, 'clicks' ) . "
			FROM {$s} s WHERE s.page_id = %d AND s.ad_id > 0 AND s.day BETWEEN %s AND %s
			GROUP BY s.ad_id ORDER BY views DESC",
			$page_id,
			$from,
			$to
		),
		ARRAY_A
	);
}

/**
 * Views and clicks per ad: [ad_id => ['views' => n, 'clicks' => n]]. All ads when $ad_ids is null.
 */
function tfp_ins_ad_totals( $from, $to, $ad_ids = null ) {
	global $wpdb;
	$s     = tfp_ins_table( 'stats' );
	$where = null === $ad_ids ? 's.ad_id > 0' : 's.ad_id IN (' . tfp_ins_id_list( $ad_ids ) . ')';
	$rows  = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT s.ad_id, ' . tfp_ins_sum( TFP_INS_AD_VIEW, 'views' ) . ', ' . tfp_ins_sum( TFP_INS_CLICK, 'clicks' ) . "
			FROM {$s} s WHERE {$where} AND s.day BETWEEN %s AND %s GROUP BY s.ad_id",
			$from,
			$to
		),
		ARRAY_A
	);
	$out = array();
	foreach ( (array) $rows as $row ) {
		$out[ (int) $row['ad_id'] ] = array(
			'views'  => (int) $row['views'],
			'clicks' => (int) $row['clicks'],
		);
	}
	return $out;
}

/**
 * Where one ad was seen and clicked: rows of page_id, views, clicks. page_id 0 = not on a post
 * (archive pages, and all history imported from AdSanity, which did not record the page).
 */
function tfp_ins_ad_pages( $ad_id, $from, $to ) {
	global $wpdb;
	$s = tfp_ins_table( 'stats' );
	return $wpdb->get_results(
		$wpdb->prepare(
			'SELECT s.page_id, ' . tfp_ins_sum( TFP_INS_AD_VIEW, 'views' ) . ', ' . tfp_ins_sum( TFP_INS_CLICK, 'clicks' ) . "
			FROM {$s} s WHERE s.ad_id = %d AND s.day BETWEEN %s AND %s GROUP BY s.page_id ORDER BY views DESC",
			$ad_id,
			$from,
			$to
		),
		ARRAY_A
	);
}

/**
 * Most clicked links across the site: url, clicks, pages (how many pages it was clicked on).
 */
function tfp_ins_top_links( $from, $to, $limit = 200 ) {
	global $wpdb;
	$s = tfp_ins_table( 'stats' );
	$l = tfp_ins_table( 'links' );
	return $wpdb->get_results(
		$wpdb->prepare(
			"SELECT l.url, l.host, SUM(s.hits) AS clicks, COUNT(DISTINCT s.page_id) AS pages
			FROM {$s} s JOIN {$l} l ON l.id = s.link_id
			WHERE s.event = %d AND s.day BETWEEN %s AND %s
			GROUP BY s.link_id ORDER BY clicks DESC LIMIT %d",
			TFP_INS_CLICK,
			$from,
			$to,
			$limit
		),
		ARRAY_A
	);
}

/**
 * Ad ids belonging to an advertiser (any status, so archived ads keep counting).
 */
function tfp_ins_advertiser_ads( $term_id ) {
	return get_posts(
		array(
			'post_type'      => TFP_INS_AD,
			// Not 'any': that leaves out statuses excluded from search, which includes Archived.
			'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private', TFP_INS_ARCHIVE ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'tax_query'      => array(
				array(
					'taxonomy' => TFP_INS_ADV,
					'terms'    => array( (int) $term_id ),
				),
			),
		)
	);
}

/**
 * Link ids whose address belongs to an advertiser.
 */
function tfp_ins_advertiser_link_ids( $term_id ) {
	global $wpdb;
	$domains = tfp_ins_advertiser_domains( $term_id );
	if ( ! $domains ) {
		return array();
	}
	$l     = tfp_ins_table( 'links' );
	$where = array();
	foreach ( $domains as $domain ) {
		$host    = strtok( $domain, '/' );
		$where[] = $wpdb->prepare( '(host = %s OR host LIKE %s)', $host, '%.' . $wpdb->esc_like( $host ) );
	}
	$rows = $wpdb->get_results( "SELECT id, url FROM {$l} WHERE " . implode( ' OR ', $where ), ARRAY_A );
	$ids  = array();
	foreach ( (array) $rows as $row ) {
		if ( tfp_ins_address_matches( $row['url'], $domains ) ) {
			$ids[] = (int) $row['id'];
		}
	}
	return $ids;
}

/**
 * Everything an advertiser report needs.
 *
 * clicks = every click that sent a reader to the advertiser: on their ads, and on any link
 * (in articles, on other pages) to their web addresses. Each click is counted once.
 */
function tfp_ins_advertiser_report( $term_id, $from, $to ) {
	global $wpdb;
	$s     = tfp_ins_table( 'stats' );
	$l     = tfp_ins_table( 'links' );
	$ads   = tfp_ins_advertiser_ads( $term_id );
	$links = tfp_ins_advertiser_link_ids( $term_id );

	$ad_totals = tfp_ins_ad_totals( $from, $to, $ads );
	$ad_views  = array_sum( wp_list_pluck( $ad_totals, 'views' ) );

	$click_rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT s.page_id, s.ad_id, l.url, SUM(s.hits) AS clicks
			FROM {$s} s LEFT JOIN {$l} l ON l.id = s.link_id
			WHERE s.event = %d AND s.day BETWEEN %s AND %s
			AND ( s.ad_id IN (" . tfp_ins_id_list( $ads ) . ') OR s.link_id IN (' . tfp_ins_id_list( $links ) . ') )
			GROUP BY s.page_id, s.ad_id, s.link_id ORDER BY clicks DESC',
			TFP_INS_CLICK,
			$from,
			$to
		),
		ARRAY_A
	);
	$click_rows = $click_rows ? $click_rows : array();

	$ad_clicks   = 0;
	$link_clicks = 0;
	foreach ( $click_rows as $row ) {
		if ( in_array( (int) $row['ad_id'], $ads, true ) ) {
			$ad_clicks += (int) $row['clicks'];
		} else {
			$link_clicks += (int) $row['clicks'];
		}
	}

	return array(
		'ads'         => $ads,
		'ad_totals'   => $ad_totals,
		'ad_views'    => $ad_views,
		'ad_clicks'   => $ad_clicks,
		'link_clicks' => $link_clicks,
		'clicks'      => $ad_clicks + $link_clicks,
		'click_rows'  => $click_rows,
		'daily'       => tfp_ins_daily( $from, $to, array( 'ads' => $ads, 'links' => $links ) ),
	);
}

/**
 * Every post an advertiser sponsors (the advertiser is set on the post), with each post's
 * page views, ad views and clicks on any link in it during the range (0 when none).
 * Rows: page_id, views, ad_views, clicks; most viewed first, then newest.
 */
function tfp_ins_sponsored_posts( $term_id, $from, $to ) {
	global $wpdb;
	$ids = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'tax_query'      => array(
				array(
					'taxonomy' => TFP_INS_ADV,
					'terms'    => array( (int) $term_id ),
				),
			),
		)
	);
	if ( ! $ids ) {
		return array();
	}
	$s    = tfp_ins_table( 'stats' );
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT s.page_id, ' . tfp_ins_sum( TFP_INS_PAGE_VIEW, 'views' ) . ', ' . tfp_ins_sum( TFP_INS_AD_VIEW, 'ad_views' ) . ', ' . tfp_ins_sum( TFP_INS_CLICK, 'clicks' ) . "
			FROM {$s} s WHERE s.page_id IN (" . tfp_ins_id_list( $ids ) . ') AND s.day BETWEEN %s AND %s GROUP BY s.page_id',
			$from,
			$to
		),
		ARRAY_A
	);
	$found = array();
	foreach ( (array) $rows as $row ) {
		$found[ (int) $row['page_id'] ] = $row;
	}
	$out = array();
	foreach ( $ids as $id ) {
		$row   = $found[ $id ] ?? array();
		$out[] = array(
			'page_id'  => (int) $id,
			'views'    => (int) ( $row['views'] ?? 0 ),
			'ad_views' => (int) ( $row['ad_views'] ?? 0 ),
			'clicks'   => (int) ( $row['clicks'] ?? 0 ),
		);
	}
	usort( $out, function ( $a, $b ) {
		return array( $b['views'], get_post_field( 'post_date', $b['page_id'] ) ) <=> array( $a['views'], get_post_field( 'post_date', $a['page_id'] ) );
	} );
	return $out;
}

/**
 * Daily totals for a chart: [day => ['views' => n, 'clicks' => n]], every day in the range present.
 *
 * $filter: ['page' => id] for one page (page views and all clicks on it),
 *          ['ad' => id] for one ad, ['ads' => ids, 'links' => ids] for an advertiser.
 */
function tfp_ins_daily( $from, $to, $filter ) {
	global $wpdb;
	$s = tfp_ins_table( 'stats' );

	if ( isset( $filter['page'] ) ) {
		$where = $wpdb->prepare( 's.page_id = %d', $filter['page'] );
		$views = TFP_INS_PAGE_VIEW;
	} elseif ( isset( $filter['ad'] ) ) {
		$where = $wpdb->prepare( 's.ad_id = %d', $filter['ad'] );
		$views = TFP_INS_AD_VIEW;
	} else {
		$where = '( s.ad_id IN (' . tfp_ins_id_list( $filter['ads'] ?? array() ) . ') OR s.link_id IN (' . tfp_ins_id_list( $filter['links'] ?? array() ) . ') )';
		$views = TFP_INS_AD_VIEW;
	}

	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT s.day, ' . tfp_ins_sum( $views, 'views' ) . ', ' . tfp_ins_sum( TFP_INS_CLICK, 'clicks' ) . "
			FROM {$s} s WHERE {$where} AND s.day BETWEEN %s AND %s GROUP BY s.day",
			$from,
			$to
		),
		ARRAY_A
	);

	$out = array();
	for ( $t = strtotime( $from . ' 12:00 UTC' ); $t <= strtotime( $to . ' 12:00 UTC' ); $t += DAY_IN_SECONDS ) {
		$out[ gmdate( 'Y-m-d', $t ) ] = array(
			'views'  => 0,
			'clicks' => 0,
		);
	}
	foreach ( (array) $rows as $row ) {
		$out[ $row['day'] ] = array(
			'views'  => (int) $row['views'],
			'clicks' => (int) $row['clicks'],
		);
	}
	return $out;
}

/**
 * Days in the range that include history imported from AdSanity.
 */
function tfp_ins_range_has_imported( $from, $to ) {
	global $wpdb;
	$s = tfp_ins_table( 'stats' );
	return (bool) $wpdb->get_var(
		$wpdb->prepare( "SELECT 1 FROM {$s} WHERE source = %d AND day BETWEEN %s AND %s LIMIT 1", TFP_INS_SOURCE_ADSANITY, $from, $to )
	);
}
