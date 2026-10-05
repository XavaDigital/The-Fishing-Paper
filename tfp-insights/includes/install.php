<?php
/**
 * Database tables.
 *
 * Stats are stored as daily totals, not one row per event: one row per
 * day + event type + page + ad + link + source, with a hit counter. That keeps
 * the table small (a busy day is a few thousand rows) and reports fast.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function tfp_ins_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'tfp_' . $name;
}

function tfp_ins_install_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$charset = $wpdb->get_charset_collate();
	$links   = tfp_ins_table( 'links' );
	$stats   = tfp_ins_table( 'stats' );

	dbDelta(
		"CREATE TABLE {$links} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			url_hash char(40) NOT NULL,
			url text NOT NULL,
			host varchar(191) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			UNIQUE KEY url_hash (url_hash),
			KEY host (host)
		) {$charset};"
	);

	dbDelta(
		"CREATE TABLE {$stats} (
			day date NOT NULL,
			event tinyint(3) unsigned NOT NULL,
			page_id bigint(20) unsigned NOT NULL DEFAULT 0,
			ad_id bigint(20) unsigned NOT NULL DEFAULT 0,
			link_id bigint(20) unsigned NOT NULL DEFAULT 0,
			source tinyint(3) unsigned NOT NULL DEFAULT 0,
			hits int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (day,event,page_id,ad_id,link_id,source),
			KEY page_day (page_id,day),
			KEY ad_day (ad_id,day),
			KEY link_day (link_id,day)
		) {$charset};"
	);

	update_option( 'tfp_ins_db_version', TFP_INS_DB_VER, false );
}

function tfp_ins_activate() {
	tfp_ins_install_tables();
	if ( ! get_option( 'tfp_ins_live_since' ) ) {
		update_option( 'tfp_ins_live_since', wp_date( 'Y-m-d' ), false );
	}
	tfp_ins_register_content_types();
	flush_rewrite_rules();
}

// Plugin updated by uploading a new zip: activation does not run, so check the table version.
add_action( 'plugins_loaded', function () {
	if ( get_option( 'tfp_ins_db_version' ) !== TFP_INS_DB_VER ) {
		tfp_ins_install_tables();
	}
} );

/**
 * The id for a URL in the links table, adding it when new.
 */
function tfp_ins_link_id( $url ) {
	global $wpdb;
	$table = tfp_ins_table( 'links' );
	$hash  = sha1( $url );

	$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE url_hash = %s", $hash ) );
	if ( $id ) {
		return (int) $id;
	}

	$host = wp_parse_url( $url, PHP_URL_HOST );
	if ( ! $host && preg_match( '/^mailto:[^@]+@(.+)$/i', $url, $m ) ) {
		$host = $m[1];
	}
	$wpdb->query(
		$wpdb->prepare(
			"INSERT IGNORE INTO {$table} (url_hash, url, host) VALUES (%s, %s, %s)",
			$hash,
			$url,
			strtolower( preg_replace( '/^www\./i', '', (string) $host ) )
		)
	);

	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE url_hash = %s", $hash ) );
}

/**
 * Adds hits to a daily total.
 */
function tfp_ins_record( $day, $event, $page_id, $ad_id, $link_id, $hits = 1, $source = TFP_INS_SOURCE_LIVE ) {
	global $wpdb;
	$table = tfp_ins_table( 'stats' );

	return $wpdb->query(
		$wpdb->prepare(
			"INSERT INTO {$table} (day, event, page_id, ad_id, link_id, source, hits) VALUES (%s, %d, %d, %d, %d, %d, %d)
			ON DUPLICATE KEY UPDATE hits = hits + VALUES(hits)",
			$day,
			$event,
			$page_id,
			$ad_id,
			$link_id,
			$source,
			$hits
		)
	);
}
