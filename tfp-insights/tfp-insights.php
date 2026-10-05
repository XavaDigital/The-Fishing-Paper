<?php
/**
 * Plugin Name: TFP Insights
 * Description: Ads and reader analytics for The Fishing Paper in one place. Manages ads (single, stacked, rotating) and counts page views, ad views and every link click on every page, so advertisers can be shown exactly what the site sent them. Replaces AdSanity.
 * Version: 1.0.6
 * Author: Xava Digital
 * Requires PHP: 7.4
 * Requires at least: 6.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const TFP_INS_VERSION = '1.0.6';
const TFP_INS_DB_VER  = '1';

// How wide the Ad / sponsor block shows an ad unless told otherwise (px): AdSanity's usual 430x400 size.
const TFP_INS_AD_WIDTH = 430;

define( 'TFP_INS_FILE', __FILE__ );
define( 'TFP_INS_DIR', plugin_dir_path( __FILE__ ) );
define( 'TFP_INS_URL', plugin_dir_url( __FILE__ ) );

// Event types stored in the stats table.
const TFP_INS_PAGE_VIEW = 1;
const TFP_INS_AD_VIEW   = 2;
const TFP_INS_CLICK     = 3;

// Where a stats row came from.
const TFP_INS_SOURCE_LIVE     = 0;
const TFP_INS_SOURCE_ADSANITY = 1;

require_once TFP_INS_DIR . 'includes/install.php';
require_once TFP_INS_DIR . 'includes/ads.php';
require_once TFP_INS_DIR . 'includes/render.php';
require_once TFP_INS_DIR . 'includes/blocks.php';
require_once TFP_INS_DIR . 'includes/collect.php';
require_once TFP_INS_DIR . 'includes/tracker.php';
require_once TFP_INS_DIR . 'includes/stats.php';
require_once TFP_INS_DIR . 'includes/reports.php';
require_once TFP_INS_DIR . 'includes/share.php';
require_once TFP_INS_DIR . 'includes/issue.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once TFP_INS_DIR . 'includes/cli.php';
}

add_action( 'elementor/widgets/register', function ( $widgets ) {
	require_once TFP_INS_DIR . 'includes/elementor-widget.php';
	$widgets->register( new TFP_Insights_Elementor_Ad_Widget() );
} );

register_activation_hook( __FILE__, 'tfp_ins_activate' );
