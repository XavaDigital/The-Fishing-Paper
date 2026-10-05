<?php
/**
 * Insights menu and report screens.
 *
 * Each report is built once as plain data (tfp_ins_build_view) and then drawn
 * as HTML, as CSV, or as the advertiser's shared page, so all three always agree.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const TFP_INS_REPORT_CAP = 'edit_others_posts';

add_action( 'admin_menu', function () {
	add_menu_page( 'Insights', 'Insights', TFP_INS_REPORT_CAP, 'tfp-insights', 'tfp_ins_reports_page', 'dashicons-chart-bar', 26 );
	add_submenu_page( 'tfp-insights', 'Reports', 'Reports', TFP_INS_REPORT_CAP, 'tfp-insights', 'tfp_ins_reports_page' );
	add_submenu_page( 'tfp-insights', 'Advertisers', 'Advertisers', 'manage_categories', 'edit-tags.php?taxonomy=' . TFP_INS_ADV . '&post_type=' . TFP_INS_AD );
	add_submenu_page( 'tfp-insights', 'Ad groups', 'Ad groups', 'manage_categories', 'edit-tags.php?taxonomy=' . TFP_INS_GROUP . '&post_type=' . TFP_INS_AD );
} );

// Keep the Insights menu open on the advertiser and ad group screens.
add_filter( 'parent_file', function ( $parent ) {
	global $current_screen;
	if ( $current_screen && in_array( $current_screen->taxonomy, array( TFP_INS_ADV, TFP_INS_GROUP ), true ) ) {
		return 'tfp-insights';
	}
	return $parent;
} );

function tfp_ins_report_url( $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => 'tfp-insights' ), $args ), admin_url( 'admin.php' ) );
}

/**
 * The date range from the request: from/to (Y-m-d), default the last 30 days, at most 3 years.
 */
function tfp_ins_request_range() {
	$valid = function ( $v ) {
		return is_string( $v ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? $v : '';
	};
	$to   = $valid( isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '' );
	$from = $valid( isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '' );
	$to   = $to ? $to : wp_date( 'Y-m-d' );
	$from = $from ? $from : wp_date( 'Y-m-d', strtotime( $to . ' -29 days' ) );
	if ( $from > $to ) {
		list( $from, $to ) = array( $to, $from );
	}
	if ( strtotime( $to ) - strtotime( $from ) > 3 * YEAR_IN_SECONDS ) {
		$from = gmdate( 'Y-m-d', strtotime( $to . ' -3 years' ) );
	}
	return array( $from, $to );
}

function tfp_ins_range_presets() {
	$today = wp_date( 'Y-m-d' );
	$first = wp_date( 'Y-m-01' );
	$last  = wp_date( 'Y-m-01', strtotime( $first . ' -1 month' ) );
	return array(
		'Last 7 days'  => array( wp_date( 'Y-m-d', strtotime( '-6 days' ) ), $today ),
		'Last 30 days' => array( wp_date( 'Y-m-d', strtotime( '-29 days' ) ), $today ),
		'This month'   => array( $first, $today ),
		'Last month'   => array( $last, gmdate( 'Y-m-t', strtotime( $last ) ) ),
		'Last 12 months' => array( wp_date( 'Y-m-d', strtotime( '-1 year +1 day' ) ), $today ),
	);
}

/* ------------------------------------------------------------------ */
/* Views as data                                                       */
/* ------------------------------------------------------------------ */

function tfp_ins_cell( $text, $url = '', $num = false ) {
	return array(
		'text' => (string) $text,
		'url'  => $url,
		'num'  => $num,
	);
}

function tfp_ins_num_cell( $n ) {
	return tfp_ins_cell( number_format_i18n( (int) $n ), '', true );
}

function tfp_ins_rate( $clicks, $views ) {
	return $views > 0 ? number_format_i18n( 100 * $clicks / $views, 1 ) . '%' : '–';
}

function tfp_ins_page_label( $page_id ) {
	if ( ! $page_id ) {
		return 'Not on a post (archive and listing pages, old ad addresses in QR codes and emails, and all history from AdSanity)';
	}
	$title = get_the_title( $page_id );
	return '' !== $title ? html_entity_decode( $title, ENT_QUOTES ) : '#' . $page_id;
}

function tfp_ins_ad_label( $ad_id ) {
	$title = get_the_title( $ad_id );
	return '' !== $title ? html_entity_decode( $title, ENT_QUOTES ) : 'Ad #' . $ad_id;
}

/**
 * One report as data: title, summary figures, optional daily chart, tables.
 *
 * @param string $view   posts|post|ads|ad|advertisers|advertiser|links
 * @param bool   $public True for the advertiser's shared page: no links into wp-admin.
 */
function tfp_ins_build_view( $view, $id, $from, $to, $public = false ) {
	$link = function ( $args ) use ( $public, $from, $to ) {
		return $public ? '' : tfp_ins_report_url( array_merge( $args, array( 'from' => $from, 'to' => $to ) ) );
	};
	$out  = array(
		'title'   => '',
		'summary' => array(),
		'chart'   => null,
		'tables'  => array(),
		'notes'   => array(),
	);

	switch ( $view ) {
		case 'post':
			$post = get_post( $id );
			if ( ! $post ) {
				return null;
			}
			$daily         = tfp_ins_daily( $from, $to, array( 'page' => $id ) );
			$out['title']  = tfp_ins_page_label( $id );
			$out['url']    = get_permalink( $id );
			$links         = tfp_ins_page_links( $id, $from, $to );
			$ads           = tfp_ins_page_ads( $id, $from, $to );
			$out['summary'] = array(
				'Page views'  => number_format_i18n( array_sum( wp_list_pluck( $daily, 'views' ) ) ),
				'Link clicks' => number_format_i18n( array_sum( wp_list_pluck( $daily, 'clicks' ) ) ),
				'Ad views'    => number_format_i18n( array_sum( wp_list_pluck( $ads, 'views' ) ) ),
			);
			$out['chart']   = array(
				'data'   => $daily,
				'labels' => array( 'Page views', 'Clicks' ),
			);
			$rows           = array();
			foreach ( $links as $row ) {
				$rows[] = array(
					tfp_ins_cell( $row['url'], $row['url'] ),
					tfp_ins_cell( $row['ad_id'] ? 'Ad: ' . tfp_ins_ad_label( $row['ad_id'] ) : 'Link in the page' ),
					tfp_ins_num_cell( $row['clicks'] ),
				);
			}
			$out['tables'][] = array(
				'title' => 'Links clicked on this page',
				'head'  => array( 'Link', 'Where', 'Clicks' ),
				'rows'  => $rows,
				'empty' => 'No link on this page was clicked in this period.',
			);
			$rows            = array();
			foreach ( $ads as $row ) {
				$rows[] = array(
					tfp_ins_cell( tfp_ins_ad_label( $row['ad_id'] ), $link( array( 'view' => 'ad', 'id' => $row['ad_id'] ) ) ),
					tfp_ins_num_cell( $row['views'] ),
					tfp_ins_num_cell( $row['clicks'] ),
					tfp_ins_cell( tfp_ins_rate( $row['clicks'], $row['views'] ), '', true ),
				);
			}
			$out['tables'][] = array(
				'title' => 'Ads on this page',
				'head'  => array( 'Ad', 'Views', 'Clicks', 'Click rate' ),
				'rows'  => $rows,
				'empty' => 'No ad views recorded on this page in this period.',
			);
			break;

		case 'ad':
			if ( TFP_INS_AD !== get_post_type( $id ) ) {
				return null;
			}
			$daily          = tfp_ins_daily( $from, $to, array( 'ad' => $id ) );
			$views          = array_sum( wp_list_pluck( $daily, 'views' ) );
			$clicks         = array_sum( wp_list_pluck( $daily, 'clicks' ) );
			$out['title']   = tfp_ins_ad_label( $id );
			$out['image']   = get_the_post_thumbnail_url( $id, 'medium' );
			$out['summary'] = array(
				'Views'      => number_format_i18n( $views ),
				'Clicks'     => number_format_i18n( $clicks ),
				'Click rate' => tfp_ins_rate( $clicks, $views ),
				'Links to'   => tfp_ins_ad_url( $id ) ? tfp_ins_ad_url( $id ) : 'no link',
			);
			$out['chart']   = array(
				'data'   => $daily,
				'labels' => array( 'Views', 'Clicks' ),
			);
			$rows           = array();
			foreach ( tfp_ins_ad_pages( $id, $from, $to ) as $row ) {
				$rows[] = array(
					tfp_ins_cell( tfp_ins_page_label( $row['page_id'] ), $row['page_id'] ? $link( array( 'view' => 'post', 'id' => $row['page_id'] ) ) : '' ),
					tfp_ins_num_cell( $row['views'] ),
					tfp_ins_num_cell( $row['clicks'] ),
				);
			}
			$out['tables'][] = array(
				'title' => 'Where it was seen',
				'head'  => array( 'Page', 'Views', 'Clicks' ),
				'rows'  => $rows,
				'empty' => 'No views or clicks in this period.',
			);
			break;

		case 'advertiser':
			$term = get_term( $id, TFP_INS_ADV );
			if ( ! $term || is_wp_error( $term ) ) {
				return null;
			}
			$r              = tfp_ins_advertiser_report( $id, $from, $to );
			$sponsored      = tfp_ins_sponsored_posts( $id, $from, $to );
			$out['title']   = $term->name;
			$out['summary'] = array(
				'Visits sent to you' => number_format_i18n( $r['clicks'] ),
				'From your ads'      => number_format_i18n( $r['ad_clicks'] ),
				'From links in articles and pages' => number_format_i18n( $r['link_clicks'] ),
				'Ad views'           => number_format_i18n( $r['ad_views'] ),
			);
			if ( $sponsored ) {
				$out['summary']['Views of your sponsored posts'] = number_format_i18n( array_sum( wp_list_pluck( $sponsored, 'views' ) ) );
			}
			$out['chart']   = array(
				'data'   => $r['daily'],
				'labels' => array( 'Ad views', 'Visits sent' ),
			);
			$rows           = array();
			foreach ( $r['ads'] as $ad_id ) {
				$t = $r['ad_totals'][ $ad_id ] ?? array(
					'views'  => 0,
					'clicks' => 0,
				);
				if ( ! $t['views'] && ! $t['clicks'] ) {
					continue;
				}
				$rows[] = array(
					tfp_ins_cell( tfp_ins_ad_label( $ad_id ), $link( array( 'view' => 'ad', 'id' => $ad_id ) ) ),
					tfp_ins_num_cell( $t['views'] ),
					tfp_ins_num_cell( $t['clicks'] ),
					tfp_ins_cell( tfp_ins_rate( $t['clicks'], $t['views'] ), '', true ),
				);
			}
			$out['tables'][] = array(
				'title' => 'Your ads',
				'head'  => array( 'Ad', 'Views', 'Clicks', 'Click rate' ),
				'rows'  => $rows,
				'empty' => 'No ad views or clicks in this period.',
			);
			if ( $sponsored ) {
				$rows = array();
				foreach ( $sponsored as $row ) {
					$rows[] = array(
						tfp_ins_cell( tfp_ins_page_label( $row['page_id'] ), $public ? get_permalink( $row['page_id'] ) : $link( array( 'view' => 'post', 'id' => $row['page_id'] ) ) ),
						tfp_ins_cell( get_the_date( 'j M Y', $row['page_id'] ) ),
						tfp_ins_num_cell( $row['views'] ),
						tfp_ins_num_cell( $row['ad_views'] ),
						tfp_ins_num_cell( $row['clicks'] ),
					);
				}
				$out['tables'][] = array(
					'title' => 'Your sponsored posts',
					'head'  => array( 'Post', 'Published', 'Page views', 'Ad views', 'Clicks on any link' ),
					'rows'  => $rows,
					'empty' => '',
				);
			}
			$rows            = array();
			foreach ( $r['click_rows'] as $row ) {
				$rows[] = array(
					tfp_ins_cell( tfp_ins_page_label( $row['page_id'] ), $row['page_id'] ? ( $public ? get_permalink( $row['page_id'] ) : $link( array( 'view' => 'post', 'id' => $row['page_id'] ) ) ) : '' ),
					tfp_ins_cell( $row['ad_id'] ? 'Ad: ' . tfp_ins_ad_label( $row['ad_id'] ) : 'Link in the page' ),
					tfp_ins_cell( (string) $row['url'], (string) $row['url'] ),
					tfp_ins_num_cell( $row['clicks'] ),
				);
			}
			$out['tables'][] = array(
				'title' => 'Where the visits came from',
				'head'  => array( 'Page', 'Clicked on', 'Went to', 'Visits' ),
				'rows'  => $rows,
				'empty' => 'No visits sent in this period.',
			);
			if ( ! $public && ! tfp_ins_advertiser_domains( $id ) ) {
				$out['notes'][] = 'This advertiser has no web addresses set, so only clicks on their ads are counted. Add their addresses under Insights → Advertisers.';
			}
			break;

		case 'posts':
			$out['title'] = 'Posts and pages';
			$rows         = array();
			foreach ( tfp_ins_page_totals( $from, $to ) as $row ) {
				$rows[] = array(
					tfp_ins_cell( tfp_ins_page_label( $row['page_id'] ), $link( array( 'view' => 'post', 'id' => $row['page_id'] ) ) ),
					tfp_ins_cell( get_the_date( 'Y-m-d', $row['page_id'] ) ),
					tfp_ins_num_cell( $row['views'] ),
					tfp_ins_num_cell( $row['clicks'] ),
					tfp_ins_num_cell( $row['ad_views'] ),
				);
			}
			$out['tables'][] = array(
				'title' => '',
				'head'  => array( 'Post or page', 'Published', 'Page views', 'Link clicks', 'Ad views' ),
				'rows'  => $rows,
				'empty' => 'Nothing recorded in this period.',
			);
			break;

		case 'ads':
			$out['title'] = 'Ads';
			$totals       = tfp_ins_ad_totals( $from, $to );
			uasort( $totals, function ( $a, $b ) {
				return $b['views'] <=> $a['views'] ?: $b['clicks'] <=> $a['clicks'];
			} );
			$rows = array();
			foreach ( $totals as $ad_id => $t ) {
				$adv    = wp_get_object_terms( $ad_id, TFP_INS_ADV, array( 'fields' => 'names' ) );
				$rows[] = array(
					tfp_ins_cell( tfp_ins_ad_label( $ad_id ), $link( array( 'view' => 'ad', 'id' => $ad_id ) ) ),
					tfp_ins_cell( is_array( $adv ) ? implode( ', ', $adv ) : '' ),
					tfp_ins_cell( TFP_INS_ARCHIVE === get_post_status( $ad_id ) ? 'Archived' : ( tfp_ins_ad_is_live( $ad_id ) ? 'Showing' : 'Not showing' ) ),
					tfp_ins_num_cell( $t['views'] ),
					tfp_ins_num_cell( $t['clicks'] ),
					tfp_ins_cell( tfp_ins_rate( $t['clicks'], $t['views'] ), '', true ),
				);
			}
			$out['tables'][] = array(
				'title' => '',
				'head'  => array( 'Ad', 'Advertiser', 'Status', 'Views', 'Clicks', 'Click rate' ),
				'rows'  => $rows,
				'empty' => 'No ad views or clicks in this period.',
			);
			break;

		case 'advertisers':
			$out['title'] = 'Advertisers';
			$rows         = array();
			$terms        = get_terms(
				array(
					'taxonomy'   => TFP_INS_ADV,
					'hide_empty' => false,
				)
			);
			$data         = array();
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				$data[] = array( $term, tfp_ins_advertiser_report( $term->term_id, $from, $to ) );
			}
			usort( $data, function ( $a, $b ) {
				return $b[1]['clicks'] <=> $a[1]['clicks'] ?: $b[1]['ad_views'] <=> $a[1]['ad_views'];
			} );
			foreach ( $data as list( $term, $r ) ) {
				$rows[] = array(
					tfp_ins_cell( $term->name, $link( array( 'view' => 'advertiser', 'id' => $term->term_id ) ) ),
					tfp_ins_num_cell( $r['ad_views'] ),
					tfp_ins_num_cell( $r['ad_clicks'] ),
					tfp_ins_num_cell( $r['link_clicks'] ),
					tfp_ins_num_cell( $r['clicks'] ),
				);
			}
			$out['tables'][] = array(
				'title' => '',
				'head'  => array( 'Advertiser', 'Ad views', 'Ad clicks', 'Link clicks', 'Visits sent' ),
				'rows'  => $rows,
				'empty' => 'No advertisers yet. Add them under Insights → Advertisers.',
			);
			break;

		case 'links':
			$out['title'] = 'Links clicked';
			$rows         = array();
			foreach ( tfp_ins_top_links( $from, $to ) as $row ) {
				$rows[] = array(
					tfp_ins_cell( $row['url'], $row['url'] ),
					tfp_ins_num_cell( $row['clicks'] ),
					tfp_ins_num_cell( $row['pages'] ),
				);
			}
			$out['tables'][] = array(
				'title' => '',
				'head'  => array( 'Link', 'Clicks', 'Pages it was clicked on' ),
				'rows'  => $rows,
				'empty' => 'No clicks in this period.',
			);
			break;

		default:
			return null;
	}

	if ( tfp_ins_range_has_imported( $from, $to ) ) {
		$out['notes'][] = 'Part of this period is history imported from AdSanity. AdSanity counted ad views and clicks but not which page they happened on, and it did not filter out bots, so those days read higher than days counted by Insights (from ' . get_option( 'tfp_ins_live_since' ) . ').';
	}

	return $out;
}

/* ------------------------------------------------------------------ */
/* Drawing                                                             */
/* ------------------------------------------------------------------ */

function tfp_ins_render_cell( $cell, $tag = 'td' ) {
	$text = esc_html( $cell['text'] );
	if ( $cell['url'] ) {
		$external = 0 !== strpos( $cell['url'], admin_url() );
		$text     = '<a href="' . esc_url( $cell['url'] ) . '"' . ( $external ? ' target="_blank" rel="noopener"' : '' ) . '>' . $text . '</a>';
	}
	return '<' . $tag . ( $cell['num'] ? ' class="num"' : '' ) . '>' . $text . '</' . $tag . '>';
}

/**
 * Two small bar charts (views, clicks) as inline SVG.
 */
function tfp_ins_render_chart( $chart ) {
	$days = array_keys( $chart['data'] );
	$n    = count( $days );
	if ( $n < 2 ) {
		return '';
	}
	$html = '<div class="tfp-charts">';
	foreach ( array( 'views', 'clicks' ) as $i => $key ) {
		$values = wp_list_pluck( $chart['data'], $key );
		$max    = max( 1, max( $values ) );
		$w      = 720;
		$h      = 90;
		$bw     = $w / $n;
		$bars   = '';
		foreach ( array_values( $values ) as $j => $v ) {
			$bh    = round( $h * $v / $max, 1 );
			$bars .= sprintf(
				'<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f"><title>%s: %s</title></rect>',
				$j * $bw + $bw * 0.1,
				$h - $bh,
				max( 0.5, $bw * 0.8 ),
				max( 0, $bh ),
				esc_html( $days[ $j ] ),
				esc_html( number_format_i18n( $v ) )
			);
		}
		$html .= sprintf(
			'<figure class="tfp-chart tfp-chart--%1$s"><figcaption>%2$s per day <span>(highest %3$s)</span></figcaption><svg viewBox="0 0 %4$d %5$d" preserveAspectRatio="none" role="img" aria-label="%2$s per day">%6$s</svg><div class="tfp-chart__axis"><span>%7$s</span><span>%8$s</span></div></figure>',
			esc_attr( $key ),
			esc_html( $chart['labels'][ $i ] ),
			esc_html( number_format_i18n( $max ) ),
			$w,
			$h,
			$bars,
			esc_html( $days[0] ),
			esc_html( $days[ $n - 1 ] )
		);
	}
	return $html . '</div>';
}

function tfp_ins_render_view( $data ) {
	$html = '';
	if ( ! empty( $data['image'] ) ) {
		$html .= '<img class="tfp-report-image" src="' . esc_url( $data['image'] ) . '" alt="">';
	}
	if ( $data['summary'] ) {
		$html .= '<div class="tfp-summary">';
		foreach ( $data['summary'] as $label => $value ) {
			$html .= '<div class="tfp-summary__item"><span class="tfp-summary__value">' . esc_html( $value ) . '</span><span class="tfp-summary__label">' . esc_html( $label ) . '</span></div>';
		}
		$html .= '</div>';
	}
	if ( $data['chart'] ) {
		$html .= tfp_ins_render_chart( $data['chart'] );
	}
	foreach ( $data['tables'] as $table ) {
		if ( $table['title'] ) {
			$html .= '<h2>' . esc_html( $table['title'] ) . '</h2>';
		}
		if ( ! $table['rows'] ) {
			$html .= '<p class="tfp-empty">' . esc_html( $table['empty'] ) . '</p>';
			continue;
		}
		$html .= '<table class="widefat striped tfp-table"><thead><tr>';
		foreach ( $table['head'] as $i => $head ) {
			$num   = ! empty( $table['rows'][0][ $i ]['num'] );
			$html .= '<th' . ( $num ? ' class="num"' : '' ) . '>' . esc_html( $head ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		foreach ( $table['rows'] as $row ) {
			$html .= '<tr>' . implode( '', array_map( 'tfp_ins_render_cell', $row ) ) . '</tr>';
		}
		$html .= '</tbody></table>';
	}
	foreach ( $data['notes'] as $note ) {
		$html .= '<p class="tfp-note">' . esc_html( $note ) . '</p>';
	}
	return $html;
}

function tfp_ins_send_csv( $data, $filename ) {
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '.csv"' );
	$out = fopen( 'php://output', 'w' );
	fwrite( $out, "\xEF\xBB\xBF" ); // Excel reads UTF-8 (macrons) correctly with a BOM.
	fputcsv( $out, array( $data['title'] ) );
	foreach ( $data['summary'] as $label => $value ) {
		fputcsv( $out, array( $label, $value ) );
	}
	foreach ( $data['tables'] as $table ) {
		fputcsv( $out, array() );
		if ( $table['title'] ) {
			fputcsv( $out, array( $table['title'] ) );
		}
		fputcsv( $out, $table['head'] );
		foreach ( $table['rows'] as $row ) {
			fputcsv(
				$out,
				array_map(
					function ( $cell ) {
						return $cell['num'] ? str_replace( array( ',', ' ' ), '', $cell['text'] ) : $cell['text'];
					},
					$row
				)
			);
		}
	}
	if ( ! empty( $data['chart'] ) ) {
		fputcsv( $out, array() );
		fputcsv( $out, array_merge( array( 'Day' ), $data['chart']['labels'] ) );
		foreach ( $data['chart']['data'] as $day => $v ) {
			fputcsv( $out, array( $day, $v['views'], $v['clicks'] ) );
		}
	}
	fclose( $out );
	exit;
}

// CSV download: same URL as the report plus format=csv.
add_action( 'admin_init', function () {
	if ( ! isset( $_GET['page'], $_GET['format'] ) || 'tfp-insights' !== $_GET['page'] || 'csv' !== $_GET['format'] ) {
		return;
	}
	if ( ! current_user_can( TFP_INS_REPORT_CAP ) ) {
		wp_die( 'Not allowed.' );
	}
	list( $from, $to ) = tfp_ins_request_range();
	$view              = isset( $_GET['view'] ) ? sanitize_key( $_GET['view'] ) : 'posts';
	$id                = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	$data              = tfp_ins_build_view( $view, $id, $from, $to );
	if ( ! $data ) {
		wp_die( 'Report not found.' );
	}
	tfp_ins_send_csv( $data, 'tfp-' . $view . ( $id ? '-' . sanitize_title( $data['title'] ) : '' ) . '-' . $from . '-to-' . $to );
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( false !== strpos( (string) $hook, 'tfp-insights' ) ) { // Reports and This issue.
		wp_enqueue_style( 'tfp-insights-admin', TFP_INS_URL . 'assets/admin.css', array(), TFP_INS_VERSION );
	}
} );

function tfp_ins_reports_page() {
	list( $from, $to ) = tfp_ins_request_range();
	$view              = isset( $_GET['view'] ) ? sanitize_key( $_GET['view'] ) : 'posts';
	$id                = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	$tabs              = array(
		'posts'       => 'Posts',
		'ads'         => 'Ads',
		'advertisers' => 'Advertisers',
		'links'       => 'Links',
	);
	$parent_tab        = array(
		'post'       => 'posts',
		'ad'         => 'ads',
		'advertiser' => 'advertisers',
	);
	$active            = $parent_tab[ $view ] ?? $view;
	$data              = tfp_ins_build_view( $view, $id, $from, $to );

	echo '<div class="wrap tfp-reports">';
	echo '<h1>Insights</h1>';

	echo '<nav class="nav-tab-wrapper">';
	foreach ( $tabs as $key => $label ) {
		printf(
			'<a href="%s" class="nav-tab%s">%s</a>',
			esc_url( tfp_ins_report_url( array( 'view' => $key, 'from' => $from, 'to' => $to ) ) ),
			$active === $key ? ' nav-tab-active' : '',
			esc_html( $label )
		);
	}
	echo '</nav>';

	// Date range.
	echo '<form class="tfp-range" method="get"><input type="hidden" name="page" value="tfp-insights">';
	printf( '<input type="hidden" name="view" value="%s">', esc_attr( $view ) );
	if ( $id ) {
		printf( '<input type="hidden" name="id" value="%d">', (int) $id );
	}
	printf(
		'<label>From <input type="date" name="from" value="%s"></label> <label>to <input type="date" name="to" value="%s"></label> <button class="button">Show</button>',
		esc_attr( $from ),
		esc_attr( $to )
	);
	echo '<span class="tfp-presets">';
	foreach ( tfp_ins_range_presets() as $label => $range ) {
		$current = array( $from, $to ) === $range;
		printf(
			'<a href="%s"%s>%s</a>',
			esc_url( tfp_ins_report_url( array( 'view' => $view, 'id' => $id ?: null, 'from' => $range[0], 'to' => $range[1] ) ) ),
			$current ? ' class="current"' : '',
			esc_html( $label )
		);
	}
	echo '</span></form>';

	if ( ! $data ) {
		echo '<p>Report not found.</p></div>';
		return;
	}

	echo '<div class="tfp-view-head">';
	if ( $id ) {
		echo '<p class="tfp-back"><a href="' . esc_url( tfp_ins_report_url( array( 'view' => $active, 'from' => $from, 'to' => $to ) ) ) . '">← All ' . esc_html( strtolower( $tabs[ $active ] ) ) . '</a></p>';
	}
	echo '<h2 class="tfp-view-title">' . esc_html( $data['title'] );
	if ( ! empty( $data['url'] ) ) {
		echo ' <a class="tfp-view-link" href="' . esc_url( $data['url'] ) . '" target="_blank" rel="noopener">View page ↗</a>';
	}
	echo '</h2>';
	printf(
		'<a class="button" href="%s">Download CSV</a>',
		esc_url( tfp_ins_report_url( array( 'view' => $view, 'id' => $id ?: null, 'from' => $from, 'to' => $to, 'format' => 'csv' ) ) )
	);
	echo '</div>';

	if ( 'advertiser' === $view ) {
		tfp_ins_share_controls( $id, $from, $to );
	}

	echo tfp_ins_render_view( $data ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped while building.
	echo '</div>';
}
