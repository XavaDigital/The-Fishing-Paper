<?php
/**
 * Ads, advertisers and ad groups.
 *
 * An ad is one creative: image + link + optional start/end dates. Keep the
 * same ad and swap its image when an advertiser sends new artwork; stats stay
 * with the ad. An ad in the "Archived" status is out of every rotation but
 * still shows where it was placed by itself (old posts).
 *
 * Advertisers hold the web addresses that count as theirs, so a report can
 * include every click to their site from anywhere, not only clicks on ads.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const TFP_INS_AD      = 'tfp_ad';
const TFP_INS_GROUP   = 'tfp_ad_group';
const TFP_INS_ADV     = 'tfp_advertiser';
const TFP_INS_ARCHIVE = 'tfp_archived';

function tfp_ins_register_content_types() {
	register_post_type(
		TFP_INS_AD,
		array(
			'labels'              => array(
				'name'                  => 'Ads',
				'singular_name'         => 'Ad',
				'add_new'               => 'Add ad',
				'add_new_item'          => 'Add ad',
				'edit_item'             => 'Edit ad',
				'search_items'          => 'Search ads',
				'not_found'             => 'No ads found',
				'all_items'             => 'Ads',
				'featured_image'        => 'Ad image',
				'set_featured_image'    => 'Set ad image',
				'remove_featured_image' => 'Remove ad image',
				'use_featured_image'    => 'Use as ad image',
			),
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => 'tfp-insights',
			'show_in_rest'        => true,
			'rest_base'           => 'tfp-ads',
			'supports'            => array( 'title', 'thumbnail' ),
			'map_meta_cap'        => true,
			'capability_type'     => 'post',
			'exclude_from_search' => true,
		)
	);

	register_post_status(
		TFP_INS_ARCHIVE,
		array(
			'label'                     => 'Archived',
			'public'                    => false,
			'internal'                  => false,
			'protected'                 => true,
			'exclude_from_search'       => true,
			'show_in_admin_all_list'    => false,
			'show_in_admin_status_list' => true,
			/* translators: %s: number of archived ads */
			'label_count'               => _n_noop( 'Archived <span class="count">(%s)</span>', 'Archived <span class="count">(%s)</span>' ),
		)
	);

	register_taxonomy(
		TFP_INS_GROUP,
		TFP_INS_AD,
		array(
			'labels'            => array(
				'name'          => 'Ad groups',
				'singular_name' => 'Ad group',
				'menu_name'     => 'Ad groups',
				'add_new_item'  => 'Add ad group',
				'edit_item'     => 'Edit ad group',
			),
			'public'            => false,
			'show_ui'           => true,
			'show_in_rest'      => true,
			'show_admin_column' => true,
			'hierarchical'      => true,
		)
	);

	register_taxonomy(
		TFP_INS_ADV,
		TFP_INS_AD,
		array(
			'labels'            => array(
				'name'              => 'Advertisers',
				'singular_name'     => 'Advertiser',
				'menu_name'         => 'Advertisers',
				'add_new_item'      => 'Add advertiser',
				'new_item_name'     => 'New advertiser name',
				'edit_item'         => 'Edit advertiser',
				'search_items'      => 'Search advertisers',
				'not_found'         => 'No advertisers found.',
				'parent_item'       => 'Parent advertiser',
				'parent_item_colon' => 'Parent advertiser:',
				'back_to_items'     => '← Back to advertisers',
			),
			// Count archived ads too; the default counts published ones only.
			'update_count_callback' => '_update_generic_term_count',
			'public'            => false,
			'show_ui'           => true,
			'show_in_rest'      => true,
			'show_admin_column' => true,
			'hierarchical'      => true,
		)
	);

	// A post's advertiser is its sponsor: its views and clicks show in that advertiser's report.
	register_taxonomy_for_object_type( TFP_INS_ADV, 'post' );
}
add_action( 'init', 'tfp_ins_register_content_types' );

/* ------------------------------------------------------------------ */
/* Ad fields                                                           */
/* ------------------------------------------------------------------ */

function tfp_ins_ad_url( $ad_id ) {
	return (string) get_post_meta( $ad_id, '_tfp_url', true );
}

/**
 * Whether an ad shows in its groups and other current locations today: active,
 * has an image, and today is inside its start/end dates. Posts it is placed in
 * show it regardless (see tfp_ins_render_ad()).
 */
function tfp_ins_ad_is_live( $ad_id ) {
	$post = get_post( $ad_id );
	if ( ! $post || TFP_INS_AD !== $post->post_type ) {
		return false;
	}
	if ( 'publish' !== $post->post_status || ! get_post_thumbnail_id( $ad_id ) ) {
		return false;
	}

	$today = wp_date( 'Y-m-d' );
	$start = get_post_meta( $ad_id, '_tfp_start', true );
	$end   = get_post_meta( $ad_id, '_tfp_end', true );

	return ( ! $start || $start <= $today ) && ( ! $end || $end >= $today );
}

add_action( 'add_meta_boxes_' . TFP_INS_AD, function () {
	add_meta_box( 'tfp-ad-details', 'Ad details', 'tfp_ins_ad_meta_box', TFP_INS_AD, 'normal', 'high' );
	add_meta_box( 'tfp-ad-posts', 'In posts', 'tfp_ins_ad_posts_box', TFP_INS_AD, 'normal', 'default' );
	add_meta_box( 'tfp-ad-stats', 'Last 30 days', 'tfp_ins_ad_stats_box', TFP_INS_AD, 'side', 'default' );
} );

function tfp_ins_ad_meta_box( $post ) {
	wp_nonce_field( 'tfp_ins_ad_save', 'tfp_ins_ad_nonce' );
	$url    = tfp_ins_ad_url( $post->ID );
	$newtab = get_post_meta( $post->ID, '_tfp_new_tab', true );
	$newtab = '' === $newtab ? '1' : $newtab;
	$start  = get_post_meta( $post->ID, '_tfp_start', true );
	$end    = get_post_meta( $post->ID, '_tfp_end', true );
	?>
	<p>
		<label for="tfp-url"><strong>Link</strong> (where a click on the ad goes; leave empty for no link)</label><br>
		<input type="url" id="tfp-url" name="tfp_url" value="<?php echo esc_attr( $url ); ?>" class="large-text" placeholder="https://">
	</p>
	<p>
		<label><input type="checkbox" name="tfp_new_tab" value="1" <?php checked( '1', $newtab ); ?>> Open the link in a new tab</label>
	</p>
	<p>
		<label for="tfp-start"><strong>Show from</strong></label>
		<input type="date" id="tfp-start" name="tfp_start" value="<?php echo esc_attr( $start ); ?>">
		&nbsp;
		<label for="tfp-end"><strong>until</strong></label>
		<input type="date" id="tfp-end" name="tfp_end" value="<?php echo esc_attr( $end ); ?>">
		<span class="description">Both optional. Outside these dates the ad is out of its groups (sidebar, banners, directory). Posts it is placed in keep showing it.</span>
	</p>
	<?php tfp_ins_ad_issue_field( $post ); ?>
	<p class="description">
		The ad image is set in the <strong>Ad image</strong> box. When the advertiser sends new artwork, replace the image here rather than adding a new ad, so the numbers stay together. Posts this ad is placed in keep the image they were published with.
		Choose where it shows with <strong>Ad groups</strong>, and set the <strong>Advertiser</strong> so it appears in their report.
	</p>
	<?php
	if ( TFP_INS_ARCHIVE === $post->post_status ) {
		echo '<p><strong>This ad is not showing now.</strong> It is out of every group (sidebar, banners, directory) but still shows in posts it is placed in. It shows again when an issue that includes it is published (see <strong>Issue</strong> above, or <strong>Insights → This issue</strong>).</p>';
	}
}

/**
 * The ad screen's Issue choice: which issue an ad in a group runs with.
 */
function tfp_ins_ad_issue_field( $post ) {
	$choices = function_exists( 'tfp_ins_issue_choices' ) ? tfp_ins_issue_choices() : array();
	if ( ! $choices ) {
		return;
	}
	$live     = tfp_ins_live_issue();
	$new      = 'auto-draft' === $post->post_status;
	$asked    = isset( $_GET['tfp_issue'] ) ? absint( $_GET['tfp_issue'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- preselects a field.
	$selected = $asked ? $asked : ( $new ? (int) $choices[0]->ID : 0 );
	$in       = $new ? array() : tfp_ins_ad_issues( $post->ID );
	$label    = function ( $issue ) use ( $live ) {
		$title = html_entity_decode( get_the_title( $issue ), ENT_QUOTES );
		return $title . ( (int) $issue->ID === $live ? ' (live now: shows straight away)' : ' (not published yet: shows when it is)' );
	};
	?>
	<p>
		<label for="tfp-issue"><strong>Issue</strong></label>
		<select id="tfp-issue" name="tfp_issue">
			<?php if ( ! $new ) : ?>
				<option value="0" <?php selected( 0, $selected ); ?>>Leave as is</option>
			<?php endif; ?>
			<?php foreach ( $choices as $issue ) : ?>
				<option value="<?php echo (int) $issue->ID; ?>" <?php selected( (int) $issue->ID, $selected ); ?>><?php echo esc_html( ( $new ? '' : 'Add to ' ) . $label( $issue ) ); ?></option>
			<?php endforeach; ?>
		</select>
		<span class="description">For ads in a group (sidebar, banners, directory): the ad joins that issue's ads. An issue not yet published changes nothing until it is.<?php echo $in ? ' In: ' . esc_html( implode( ', ', array_map( function ( $i ) { return html_entity_decode( get_the_title( $i ), ENT_QUOTES ); }, $in ) ) ) . '.' : ''; ?></span>
	</p>
	<?php
}

function tfp_ins_ad_posts_box( $post ) {
	$posts = tfp_ins_ad_placements()[ $post->ID ] ?? array();
	if ( ! $posts ) {
		echo '<p>Not placed in any post. Posts show an ad with the <strong>Ad</strong> block.</p>';
		return;
	}
	printf(
		'<p>Placed in <strong>%s</strong> with the Ad block. These posts keep the image they were published with when you replace the image here; the new image shows in the ad&#8217;s groups.</p><ul style="margin-left:1.5em;list-style:disc">',
		esc_html( sprintf( _n( '%s post', '%s posts', count( $posts ) ), number_format_i18n( count( $posts ) ) ) )
	);
	foreach ( array_slice( $posts, 0, 10 ) as $id ) {
		printf( '<li><a href="%s">%s</a> <span class="description">%s</span></li>', esc_url( get_permalink( $id ) ), esc_html( get_the_title( $id ) ), esc_html( get_the_date( 'j M Y', $id ) ) );
	}
	echo '</ul>';
	if ( count( $posts ) > 10 ) {
		echo '<p class="description">' . esc_html( sprintf( 'and %s more.', number_format_i18n( count( $posts ) - 10 ) ) ) . '</p>';
	}
	echo '<p><label><input type="checkbox" name="tfp_update_placed" value="1"> Also show this ad&#8217;s image in these posts when I save (for example, to correct a mistake in the artwork)</label></p>';
}

function tfp_ins_ad_stats_box( $post ) {
	$to   = wp_date( 'Y-m-d' );
	$from = wp_date( 'Y-m-d', strtotime( '-29 days' ) );
	$row  = tfp_ins_ad_totals( $from, $to, array( $post->ID ) );
	$row  = $row[ $post->ID ] ?? array(
		'views'  => 0,
		'clicks' => 0,
	);
	printf(
		'<p>%s views<br>%s clicks</p><p><a href="%s">Full report</a></p>',
		esc_html( number_format_i18n( $row['views'] ) ),
		esc_html( number_format_i18n( $row['clicks'] ) ),
		esc_url( tfp_ins_report_url( array( 'view' => 'ad', 'id' => $post->ID ) ) )
	);
}

add_action( 'save_post_' . TFP_INS_AD, function ( $post_id ) {
	if ( ! isset( $_POST['tfp_ins_ad_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['tfp_ins_ad_nonce'] ), 'tfp_ins_ad_save' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$url = isset( $_POST['tfp_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['tfp_url'] ) ) ) : '';
	update_post_meta( $post_id, '_tfp_url', $url );
	update_post_meta( $post_id, '_tfp_new_tab', empty( $_POST['tfp_new_tab'] ) ? '0' : '1' );
	foreach ( array( 'start', 'end' ) as $field ) {
		$value = isset( $_POST[ 'tfp_' . $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'tfp_' . $field ] ) ) : '';
		update_post_meta( $post_id, '_tfp_' . $field, preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : '' );
	}

	if ( ! empty( $_POST['tfp_update_placed'] ) && get_post_thumbnail_id( $post_id ) ) {
		tfp_ins_set_placed_image( $post_id, (int) get_post_thumbnail_id( $post_id ) );
	}

	// No advertiser chosen: use the one whose web address matches the link.
	if ( $url && ! wp_get_object_terms( $post_id, TFP_INS_ADV, array( 'fields' => 'ids' ) ) ) {
		$adv = tfp_ins_advertiser_for_url( $url );
		if ( $adv ) {
			wp_set_object_terms( $post_id, array( $adv ), TFP_INS_ADV );
		}
	}

	// The issue it runs with (ads in a group only). Changing its status below saves the ad
	// again, so this runs once per request.
	static $joined = false;
	$issue = isset( $_POST['tfp_issue'] ) ? absint( $_POST['tfp_issue'] ) : 0;
	if ( $issue && ! $joined && in_array( get_post_status( $post_id ), array( 'publish', TFP_INS_ARCHIVE ), true ) && function_exists( 'tfp_ins_ad_join_issue' ) ) {
		$joined = true;
		$result = tfp_ins_ad_join_issue( $post_id, $issue );
		if ( $result ) {
			$title = html_entity_decode( get_the_title( $issue ), ENT_QUOTES );
			set_transient(
				'tfp_ins_ad_notice_' . get_current_user_id(),
				'live' === $result
					? "This ad is in {$title}'s ads and is showing now."
					: "This ad is in {$title}'s ads. It stays hidden until {$title} is published.",
				MINUTE_IN_SECONDS
			);
		}
	}
}, 20 );

add_action( 'admin_notices', function () {
	$screen = get_current_screen();
	if ( ! $screen || TFP_INS_AD !== $screen->post_type || 'post' !== $screen->base ) {
		return;
	}
	$notice = get_transient( 'tfp_ins_ad_notice_' . get_current_user_id() );
	if ( $notice ) {
		delete_transient( 'tfp_ins_ad_notice_' . get_current_user_id() );
		printf( '<div class="notice notice-info is-dismissible"><p>%s</p></div>', esc_html( $notice ) );
	}
} );

/* ------------------------------------------------------------------ */
/* Ads list screen                                                     */
/* ------------------------------------------------------------------ */

add_filter( 'manage_' . TFP_INS_AD . '_posts_columns', function ( $cols ) {
	$new = array(
		'cb'        => $cols['cb'],
		'tfp_image' => 'Image',
		'title'     => 'Ad',
		'tfp_link'  => 'Link',
	);
	foreach ( $cols as $key => $label ) {
		if ( ! isset( $new[ $key ] ) && 'date' !== $key ) {
			$new[ $key ] = $label;
		}
	}
	$new['tfp_status'] = 'Showing';
	$new['tfp_posts']  = 'In posts';
	$new['tfp_stats']  = 'Views / clicks (30 days)';
	return $new;
} );

add_action( 'manage_' . TFP_INS_AD . '_posts_custom_column', function ( $col, $post_id ) {
	static $stats = null;
	switch ( $col ) {
		case 'tfp_image':
			echo get_the_post_thumbnail( $post_id, 'medium', array( 'style' => 'display:block;width:auto;height:auto;max-width:80px;max-height:80px' ) );
			break;
		case 'tfp_link':
			$url = tfp_ins_ad_url( $post_id );
			echo $url ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( preg_replace( '#^https?://(www\.)?#', '', $url ) ) . '</a>' : '&mdash;';
			break;
		case 'tfp_status':
			$post = get_post( $post_id );
			if ( TFP_INS_ARCHIVE === $post->post_status ) {
				echo 'Archived: in posts only';
			} elseif ( 'publish' !== $post->post_status ) {
				echo esc_html( ucfirst( $post->post_status ) );
			} elseif ( ! get_post_thumbnail_id( $post_id ) ) {
				echo '<strong>No image</strong>';
			} else {
				$start = get_post_meta( $post_id, '_tfp_start', true );
				$end   = get_post_meta( $post_id, '_tfp_end', true );
				$today = wp_date( 'Y-m-d' );
				if ( $start && $start > $today ) {
					echo 'From ' . esc_html( $start );
				} elseif ( $end && $end < $today ) {
					echo 'Ended ' . esc_html( $end ) . ': in posts only';
				} else {
					echo 'Yes' . ( $end ? ' (until ' . esc_html( $end ) . ')' : '' );
				}
			}
			break;
		case 'tfp_posts':
			$count = count( tfp_ins_ad_placements()[ $post_id ] ?? array() );
			echo $count ? '<a href="' . esc_url( get_edit_post_link( $post_id ) ) . '#tfp-ad-posts">' . esc_html( number_format_i18n( $count ) ) . '</a>' : '&mdash;';
			break;
		case 'tfp_stats':
			if ( null === $stats ) {
				global $wp_query;
				$ids   = wp_list_pluck( $wp_query->posts, 'ID' );
				$stats = tfp_ins_ad_totals( wp_date( 'Y-m-d', strtotime( '-29 days' ) ), wp_date( 'Y-m-d' ), $ids );
			}
			$row = $stats[ $post_id ] ?? array(
				'views'  => 0,
				'clicks' => 0,
			);
			printf(
				'<a href="%s">%s / %s</a>',
				esc_url( tfp_ins_report_url( array( 'view' => 'ad', 'id' => $post_id ) ) ),
				esc_html( number_format_i18n( $row['views'] ) ),
				esc_html( number_format_i18n( $row['clicks'] ) )
			);
			break;
	}
}, 10, 2 );

// Archive / Restore row actions (custom statuses have no place in the editor's status menu).
add_filter( 'post_row_actions', function ( $actions, $post ) {
	if ( TFP_INS_AD !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
		return $actions;
	}
	$to = TFP_INS_ARCHIVE === $post->post_status ? 'publish' : TFP_INS_ARCHIVE;
	if ( 'publish' === $post->post_status || TFP_INS_ARCHIVE === $post->post_status ) {
		$url                   = wp_nonce_url( admin_url( 'admin-post.php?action=tfp_ins_ad_status&id=' . $post->ID . '&to=' . $to ), 'tfp_ins_ad_status_' . $post->ID );
		$actions['tfp_status'] = '<a href="' . esc_url( $url ) . '">' . ( 'publish' === $to ? 'Restore' : 'Archive' ) . '</a>';
	}
	return $actions;
}, 10, 2 );

/**
 * Archives an active ad (to = TFP_INS_ARCHIVE) or restores an archived one (to = 'publish').
 * True when the ad changed.
 */
function tfp_ins_set_ad_status( $id, $to, $check_cap = true ) {
	$from = TFP_INS_ARCHIVE === $to ? 'publish' : TFP_INS_ARCHIVE;
	if ( TFP_INS_AD !== get_post_type( $id ) || $from !== get_post_status( $id ) || ( $check_cap && ! current_user_can( 'edit_post', $id ) ) ) {
		return false;
	}
	wp_update_post(
		array(
			'ID'          => $id,
			'post_status' => $to,
		)
	);
	return true;
}

add_action( 'admin_post_tfp_ins_ad_status', function () {
	$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	$to = isset( $_GET['to'] ) && TFP_INS_ARCHIVE === $_GET['to'] ? TFP_INS_ARCHIVE : 'publish';
	check_admin_referer( 'tfp_ins_ad_status_' . $id );
	if ( TFP_INS_AD !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
		wp_die( 'Not allowed.' );
	}
	tfp_ins_set_ad_status( $id, $to );
	wp_safe_redirect( admin_url( 'edit.php?post_type=' . TFP_INS_AD ) );
	exit;
} );

// Bulk Archive / Restore, for turning over the ads when a new issue comes out.
add_filter( 'bulk_actions-edit-' . TFP_INS_AD, function ( $actions ) {
	$actions['tfp_archive'] = 'Archive';
	$actions['tfp_restore'] = 'Restore';
	return $actions;
} );

add_filter( 'handle_bulk_actions-edit-' . TFP_INS_AD, function ( $redirect, $action, $ids ) {
	if ( ! in_array( $action, array( 'tfp_archive', 'tfp_restore' ), true ) ) {
		return $redirect;
	}
	$to      = 'tfp_archive' === $action ? TFP_INS_ARCHIVE : 'publish';
	$changed = 0;
	foreach ( array_map( 'absint', $ids ) as $id ) {
		$changed += tfp_ins_set_ad_status( $id, $to ) ? 1 : 0;
	}
	$key = 'tfp_archive' === $action ? 'tfp_archived' : 'tfp_restored';
	return add_query_arg( $key, $changed, remove_query_arg( array( 'tfp_archived', 'tfp_restored' ), $redirect ) );
}, 10, 3 );

add_action( 'admin_notices', function () {
	$screen = get_current_screen();
	if ( ! $screen || 'edit-' . TFP_INS_AD !== $screen->id ) {
		return;
	}
	foreach ( array( 'tfp_archived' => '%s archived: out of every group, still in the posts they are placed in.', 'tfp_restored' => '%s restored: back in their groups.' ) as $key => $text ) {
		if ( isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- display only.
			$n = absint( $_GET[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( sprintf( $text, sprintf( _n( '%s ad', '%s ads', $n ), number_format_i18n( $n ) ) ) ) );
		}
	}
} );

/* ------------------------------------------------------------------ */
/* Ads placed in posts                                                 */
/* ------------------------------------------------------------------ */

/**
 * The Ad blocks in some content: list of [ id, image, block markup ].
 */
function tfp_ins_ad_blocks( $content ) {
	$out = array();
	if ( preg_match_all( '#<!--\s+wp:tfp/ad\s+(\{.*?\})\s+/-->#s', (string) $content, $matches, PREG_SET_ORDER ) ) {
		foreach ( $matches as $m ) {
			$attrs = json_decode( $m[1], true );
			if ( ! empty( $attrs['id'] ) ) {
				$out[] = array( (int) $attrs['id'], (int) ( $attrs['image'] ?? 0 ), $m[0] );
			}
		}
	}
	return $out;
}

/**
 * Posts that show each ad with the Ad block: [ ad id => [ post ids, newest first ] ].
 */
function tfp_ins_ad_placements() {
	$cached = get_transient( 'tfp_ins_placements' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	global $wpdb;
	$rows = $wpdb->get_results(
		"SELECT ID, post_content FROM {$wpdb->posts}
		WHERE post_type NOT IN ('revision', '" . TFP_INS_AD . "') AND post_status NOT IN ('trash', 'auto-draft', 'inherit')
		AND post_content LIKE '%wp:tfp/ad {%' ORDER BY post_date DESC",
		ARRAY_A
	);
	$out = array();
	foreach ( $rows as $row ) {
		foreach ( tfp_ins_ad_blocks( $row['post_content'] ) as $block ) {
			$out[ $block[0] ][ (int) $row['ID'] ] = (int) $row['ID'];
		}
	}
	$out = array_map( 'array_values', $out );
	set_transient( 'tfp_ins_placements', $out, DAY_IN_SECONDS );
	return $out;
}

function tfp_ins_forget_placements() {
	delete_transient( 'tfp_ins_placements' );
}
add_action( 'save_post', function ( $post_id, $post ) {
	if ( 'revision' !== $post->post_type ) {
		tfp_ins_forget_placements();
	}
}, 10, 2 );
add_action( 'deleted_post', 'tfp_ins_forget_placements' );
add_action( 'trashed_post', 'tfp_ins_forget_placements' );
add_action( 'untrashed_post', 'tfp_ins_forget_placements' );

/**
 * Fixes the image shown by Ad blocks.
 *
 * $image null: blocks without an image get their ad's current image (what the post was published with).
 * $image id:   blocks get that image. $image 0: blocks lose their fixed image (they show the ad's current image).
 * $only_ad:    change only the blocks of this ad.
 */
function tfp_ins_pin_ad_images( $content, $image = null, $only_ad = 0 ) {
	return preg_replace_callback(
		'#<!--\s+wp:tfp/ad\s+(\{.*?\})\s+/-->#s',
		function ( $m ) use ( $image, $only_ad ) {
			$attrs = json_decode( $m[1], true );
			$id    = (int) ( $attrs['id'] ?? 0 );
			if ( ! is_array( $attrs ) || ! $id || ( $only_ad && $id !== $only_ad ) ) {
				return $m[0];
			}
			if ( null === $image ) {
				if ( ! empty( $attrs['image'] ) ) {
					return $m[0];
				}
				$attrs['image'] = (int) get_post_thumbnail_id( $id );
			} else {
				$attrs['image'] = (int) $image;
			}
			if ( ! $attrs['image'] ) {
				unset( $attrs['image'] );
			}
			return '<!-- wp:tfp/ad ' . serialize_block_attributes( $attrs ) . ' /-->';
		},
		(string) $content
	);
}

/*
 * A post keeps the artwork its ads had when it was first published. Until then it shows
 * each ad's current artwork, so a draft copied from last month's post shows this month's.
 *
 * - Saving a post that has never been published removes fixed images from its Ad blocks.
 * - First publishing (including a scheduled post going live) fixes every Ad block to the
 *   ad's current image, and records that in _tfp_pinned_post (= the post's own id, so a
 *   copy of a published post, meta and all, is still treated as new).
 * - Saving a published post fixes any Ad block that has no image yet (one added later).
 */
function tfp_ins_post_was_published( $post_id ) {
	return $post_id && (int) get_post_meta( $post_id, '_tfp_pinned_post', true ) === (int) $post_id;
}

add_filter( 'wp_insert_post_data', function ( $data, $postarr ) {
	if ( TFP_INS_AD === $data['post_type'] || false === strpos( $data['post_content'], 'wp:tfp/ad {' ) ) {
		return $data;
	}
	$post_id = (int) ( $postarr['ID'] ?? 0 );
	if ( in_array( $data['post_status'], array( 'publish', 'private', 'future' ), true ) ) {
		$data['post_content'] = wp_slash( tfp_ins_pin_ad_images( wp_unslash( $data['post_content'] ) ) );
	} elseif ( in_array( $data['post_status'], array( 'draft', 'pending', 'auto-draft' ), true ) && ! tfp_ins_post_was_published( $post_id ) ) {
		$data['post_content'] = wp_slash( tfp_ins_pin_ad_images( wp_unslash( $data['post_content'] ), 0 ) );
	}
	return $data;
}, 10, 2 );

add_action( 'transition_post_status', function ( $new, $old, $post ) {
	if ( 'publish' !== $new || 'publish' === $old || TFP_INS_AD === $post->post_type || 'revision' === $post->post_type ) {
		return;
	}
	if ( false === strpos( $post->post_content, 'wp:tfp/ad {' ) || tfp_ins_post_was_published( $post->ID ) ) {
		return;
	}
	global $wpdb;
	$content = (string) $wpdb->get_var( $wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE ID = %d", $post->ID ) );
	$fixed   = tfp_ins_pin_ad_images( tfp_ins_pin_ad_images( $content, 0 ) );
	if ( $fixed !== $content ) {
		$wpdb->update( $wpdb->posts, array( 'post_content' => $fixed ), array( 'ID' => $post->ID ) );
		clean_post_cache( $post->ID );
	}
	update_post_meta( $post->ID, '_tfp_pinned_post', $post->ID );
	tfp_ins_forget_placements();
}, 10, 3 );

/**
 * Advertiser ids of the ads placed in some content (the post's likely sponsors).
 */
function tfp_ins_suggested_sponsors( $content ) {
	$ids = array();
	foreach ( tfp_ins_ad_blocks( $content ) as $block ) {
		foreach ( wp_get_object_terms( $block[0], TFP_INS_ADV, array( 'fields' => 'ids' ) ) as $term_id ) {
			$ids[ (int) $term_id ] = (int) $term_id;
		}
	}
	return array_values( $ids );
}

/**
 * A post's sponsors as its Ad / sponsor blocks say: each ad's advertiser, or the sponsor
 * chosen in a block without an ad. null when the post has no such block (sponsor left as is).
 */
function tfp_ins_block_sponsors( $content ) {
	if ( ! preg_match_all( '#<!--\s+wp:tfp/ad(?:\s+(\{.*?\}))?\s+/-->#s', (string) $content, $matches ) ) {
		return null;
	}
	$ids = array();
	foreach ( $matches[1] as $json ) {
		$attrs = $json ? (array) json_decode( $json, true ) : array();
		if ( ! empty( $attrs['id'] ) ) {
			$terms = wp_get_object_terms( (int) $attrs['id'], TFP_INS_ADV, array( 'fields' => 'ids' ) );
		} else {
			$terms = ! empty( $attrs['sponsor'] ) ? array( (int) $attrs['sponsor'] ) : array();
		}
		foreach ( is_array( $terms ) ? $terms : array() as $term_id ) {
			if ( term_exists( (int) $term_id, TFP_INS_ADV ) ) {
				$ids[ (int) $term_id ] = (int) $term_id;
			}
		}
	}
	return array_values( $ids );
}

// The sponsor is set in the post's Ad / sponsor block; keep the post's advertisers in step.
add_action( 'save_post_post', function ( $post_id, $post ) {
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}
	$sponsors = tfp_ins_block_sponsors( $post->post_content );
	if ( null !== $sponsors ) {
		wp_set_object_terms( $post_id, $sponsors, TFP_INS_ADV );
	}
}, 20, 2 );

// Sponsors are set in the block, so Quick Edit does not offer them.
add_filter( 'quick_edit_show_taxonomy', function ( $show, $taxonomy, $post_type ) {
	return TFP_INS_ADV === $taxonomy && 'post' === $post_type ? false : $show;
}, 10, 3 );

// What the editor's Ad / sponsor block needs to create an ad (its link) or an advertiser
// (their web addresses) on the spot.
add_action( 'rest_api_init', function () {
	register_rest_field(
		TFP_INS_AD,
		'tfp_url',
		array(
			'get_callback'    => function ( $ad ) {
				return tfp_ins_ad_url( $ad['id'] );
			},
			'update_callback' => function ( $value, $post ) {
				if ( ! current_user_can( 'edit_post', $post->ID ) ) {
					return new WP_Error( 'rest_forbidden', 'Not allowed.', array( 'status' => 403 ) );
				}
				update_post_meta( $post->ID, '_tfp_url', esc_url_raw( trim( (string) $value ) ) );
				return true;
			},
			'schema'          => array(
				'type'        => 'string',
				'description' => 'Where a click on the ad goes.',
			),
		)
	);
} );
add_action( 'init', function () {
	register_term_meta(
		TFP_INS_ADV,
		'tfp_domains',
		array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => function ( $value ) {
				$lines = array_filter( array_map( 'tfp_ins_normalise_address', preg_split( '/[\s,]+/', (string) $value ) ) );
				return implode( "\n", array_unique( $lines ) );
			},
			'auth_callback'     => function () {
				return current_user_can( 'manage_categories' );
			},
		)
	);
}, 20 );

// An ad made through the REST API (the editor's block) with a link and no advertiser
// gets the advertiser whose web address matches the link.
add_action( 'rest_after_insert_' . TFP_INS_AD, function ( $post ) {
	$url = tfp_ins_ad_url( $post->ID );
	if ( $url && ! wp_get_object_terms( $post->ID, TFP_INS_ADV, array( 'fields' => 'ids' ) ) ) {
		$adv = tfp_ins_advertiser_for_url( $url );
		if ( $adv ) {
			wp_set_object_terms( $post->ID, array( $adv ), TFP_INS_ADV );
		}
	}
} );

/**
 * Shows $image in every post the ad is placed in. Number of posts changed.
 */
function tfp_ins_set_placed_image( $ad_id, $image ) {
	global $wpdb;
	$changed = 0;
	foreach ( tfp_ins_ad_placements()[ $ad_id ] ?? array() as $post_id ) {
		$old = (string) get_post_field( 'post_content', $post_id, 'raw' );
		$new = tfp_ins_pin_ad_images( $old, (int) $image, (int) $ad_id );
		if ( $new !== $old ) {
			$wpdb->update( $wpdb->posts, array( 'post_content' => $new ), array( 'ID' => $post_id ) );
			clean_post_cache( $post_id );
			$changed++;
		}
	}
	tfp_ins_forget_placements();
	return $changed;
}

/* ------------------------------------------------------------------ */
/* Advertiser web addresses                                            */
/* ------------------------------------------------------------------ */

/**
 * Normalised web addresses that count as an advertiser's: host (no www)
 * plus an optional path, e.g. "gunworks.co.nz" or "facebook.com/marlboroughbowhunters".
 */
function tfp_ins_advertiser_domains( $term_id ) {
	$raw = (string) get_term_meta( $term_id, 'tfp_domains', true );
	$out = array();
	foreach ( preg_split( '/[\s,]+/', $raw ) as $entry ) {
		$entry = tfp_ins_normalise_address( $entry );
		if ( '' !== $entry ) {
			$out[] = $entry;
		}
	}
	return array_values( array_unique( $out ) );
}

/**
 * "https://www.Gunworks.co.nz/shop/?x=1" -> "gunworks.co.nz/shop"; "mailto:a@b.nz" -> "b.nz".
 */
function tfp_ins_normalise_address( $value ) {
	$value = strtolower( trim( (string) $value ) );
	if ( '' === $value ) {
		return '';
	}
	if ( preg_match( '/^mailto:[^@]+@([^?]+)/', $value, $m ) ) {
		return preg_replace( '/^www\./', '', $m[1] );
	}
	$value = preg_replace( '#^[a-z]+://#', '', $value );
	$value = preg_replace( '/[?#].*$/', '', $value );
	$value = preg_replace( '/^www\./', '', $value );
	return rtrim( $value, '/' );
}

function tfp_ins_address_matches( $url, $domains ) {
	$addr = tfp_ins_normalise_address( $url );
	foreach ( $domains as $domain ) {
		$host = strtok( $domain, '/' );
		$path = substr( $domain, strlen( $host ) );
		$ahost = strtok( $addr, '/' );
		$apath = substr( $addr, strlen( $ahost ) );
		$host_ok = $ahost === $host || substr( $ahost, -strlen( '.' . $host ) ) === '.' . $host;
		if ( $host_ok && ( '' === $path || 0 === strpos( $apath . '/', rtrim( $path, '/' ) . '/' ) ) ) {
			return true;
		}
	}
	return false;
}

function tfp_ins_advertiser_for_url( $url ) {
	$terms = get_terms(
		array(
			'taxonomy'   => TFP_INS_ADV,
			'hide_empty' => false,
		)
	);
	foreach ( is_array( $terms ) ? $terms : array() as $term ) {
		if ( tfp_ins_address_matches( $url, tfp_ins_advertiser_domains( $term->term_id ) ) ) {
			return $term->term_id;
		}
	}
	return 0;
}

function tfp_ins_advertiser_fields( $term = null ) {
	$domains = $term ? (string) get_term_meta( $term->term_id, 'tfp_domains', true ) : '';
	$help    = 'One per line, e.g. <code>gunworks.co.nz</code>. Every click to these addresses from anywhere on the site counts towards this advertiser. For a shared site add the path, e.g. <code>facebook.com/marlboroughbowhunters</code>.';
	if ( $term ) {
		?>
		<tr class="form-field">
			<th scope="row"><label for="tfp-domains">Web addresses</label></th>
			<td><textarea id="tfp-domains" name="tfp_domains" rows="4"><?php echo esc_textarea( $domains ); ?></textarea><p class="description"><?php echo wp_kses_post( $help ); ?></p></td>
		</tr>
		<?php
	} else {
		?>
		<div class="form-field">
			<label for="tfp-domains">Web addresses</label>
			<textarea id="tfp-domains" name="tfp_domains" rows="4"></textarea>
			<p><?php echo wp_kses_post( $help ); ?></p>
		</div>
		<?php
	}
}
add_action( TFP_INS_ADV . '_add_form_fields', function () {
	tfp_ins_advertiser_fields();
} );
add_action( TFP_INS_ADV . '_edit_form_fields', 'tfp_ins_advertiser_fields' );

function tfp_ins_save_advertiser_fields( $term_id ) {
	if ( ! isset( $_POST['tfp_domains'] ) || ! current_user_can( 'manage_categories' ) ) {
		return;
	}
	$lines = array_filter( array_map( 'tfp_ins_normalise_address', preg_split( '/[\s,]+/', wp_unslash( $_POST['tfp_domains'] ) ) ) );
	update_term_meta( $term_id, 'tfp_domains', implode( "\n", array_unique( $lines ) ) );
}
add_action( 'created_' . TFP_INS_ADV, 'tfp_ins_save_advertiser_fields' );
add_action( 'edited_' . TFP_INS_ADV, 'tfp_ins_save_advertiser_fields' );

add_filter( 'manage_edit-' . TFP_INS_ADV . '_columns', function ( $cols ) {
	unset( $cols['description'], $cols['slug'] );
	$cols['tfp_domains'] = 'Web addresses';
	$cols['tfp_report']  = 'Report';
	return $cols;
} );
add_filter( 'manage_' . TFP_INS_ADV . '_custom_column', function ( $out, $col, $term_id ) {
	if ( 'tfp_domains' === $col ) {
		return esc_html( implode( ', ', tfp_ins_advertiser_domains( $term_id ) ) );
	}
	if ( 'tfp_report' === $col ) {
		return '<a href="' . esc_url( tfp_ins_report_url( array( 'view' => 'advertiser', 'id' => $term_id ) ) ) . '">View report</a>';
	}
	return $out;
}, 10, 3 );
