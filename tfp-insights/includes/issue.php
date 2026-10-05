<?php
/**
 * Insights → This issue: which ads run with which issue.
 *
 * Each issue has a list of ads: the ads in groups (sidebar, banners, directory, Our
 * Advertisers). The site always shows the list of the newest published issue. When an
 * issue is published (or a scheduled one goes live) its ads become Active and every other
 * ad in a group is Archived, so the previous issue's advertisers run right up to release
 * day. Setting an issue back to draft brings back the previous issue's ads. A list saved
 * for an issue not yet published changes nothing until it is published. Ads in no group
 * (placed in posts only) are left alone.
 *
 * Also: JetEngine's relation picker lists draft issues and draft posts, so articles can be
 * linked to an issue without publishing it first.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', function () {
	add_submenu_page( 'tfp-insights', 'This issue', 'This issue', TFP_INS_REPORT_CAP, 'tfp-insights-issue', 'tfp_ins_issue_page', 1 );
}, 20 );

/**
 * Issues, newest first (by date), of any status but trash.
 */
function tfp_ins_recent_issues( $limit = 12 ) {
	if ( ! post_type_exists( 'issues' ) ) {
		return array();
	}
	return get_posts(
		array(
			'post_type'   => 'issues',
			'post_status' => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'numberposts' => $limit,
			'orderby'     => 'date',
			'order'       => 'DESC',
		)
	);
}

/**
 * The issue the site's ads follow: the newest published issue. 0 when there is none.
 */
function tfp_ins_live_issue() {
	if ( ! post_type_exists( 'issues' ) ) {
		return 0;
	}
	$ids = get_posts(
		array(
			'post_type'   => 'issues',
			'post_status' => 'publish',
			'numberposts' => 1,
			'orderby'     => 'date',
			'order'       => 'DESC',
			'fields'      => 'ids',
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * An issue's ad list, or null when none was saved for it.
 */
function tfp_ins_issue_list( $issue_id ) {
	if ( ! $issue_id || ! metadata_exists( 'post', $issue_id, '_tfp_issue_ads' ) ) {
		return null;
	}
	return array_map( 'intval', (array) get_post_meta( $issue_id, '_tfp_issue_ads', true ) );
}

/**
 * The list an issue starts from on the screen: its own; for an issue not yet published,
 * the live issue's; else the closest earlier issue's; else the ads showing now.
 * Returns [ ad ids, the issue they came from or 0 ].
 */
function tfp_ins_issue_starting_list( $issue_id ) {
	$own = tfp_ins_issue_list( $issue_id );
	if ( null !== $own ) {
		return array( $own, 0 );
	}
	$live = tfp_ins_live_issue();
	if ( $live && $live !== $issue_id && 'publish' !== get_post_status( $issue_id ) ) {
		$list = tfp_ins_issue_list( $live );
		if ( null !== $list ) {
			return array( $list, $live );
		}
	}
	$date = $issue_id ? get_post_field( 'post_date', $issue_id ) : '';
	foreach ( tfp_ins_recent_issues( 40 ) as $issue ) {
		if ( $issue->ID !== $issue_id && ( ! $date || $issue->post_date <= $date ) ) {
			$list = tfp_ins_issue_list( $issue->ID );
			if ( null !== $list ) {
				return array( $list, $issue->ID );
			}
		}
	}
	$showing = array_values( array_filter( tfp_ins_rotation_ads(), function ( $id ) { return 'publish' === get_post_status( $id ); } ) );
	return array( $showing, 0 );
}

/**
 * Ads in at least one group (the ones issues decide about), active or archived.
 */
function tfp_ins_rotation_ads() {
	return get_posts(
		array(
			'post_type'   => TFP_INS_AD,
			'post_status' => array( 'publish', TFP_INS_ARCHIVE ),
			'numberposts' => -1,
			'fields'      => 'ids',
			'tax_query'   => array(
				array(
					'taxonomy' => TFP_INS_GROUP,
					'operator' => 'EXISTS',
				),
			),
		)
	);
}

/**
 * Makes the ads in groups match a list: listed ones Active, the rest Archived.
 * Returns [ brought back, archived ].
 */
function tfp_ins_apply_ad_list( $list ) {
	$restored = 0;
	$archived = 0;
	foreach ( tfp_ins_rotation_ads() as $id ) {
		if ( in_array( (int) $id, $list, true ) ) {
			$restored += tfp_ins_set_ad_status( $id, 'publish', false ) ? 1 : 0;
		} else {
			$archived += tfp_ins_set_ad_status( $id, TFP_INS_ARCHIVE, false ) ? 1 : 0;
		}
	}
	return array( $restored, $archived );
}

/**
 * Shows the live issue's ads. Nothing happens when the live issue has no list (so
 * publishing an issue nobody set ads for leaves the ads as they are).
 */
function tfp_ins_apply_live_issue() {
	$list = tfp_ins_issue_list( tfp_ins_live_issue() );
	return null === $list ? null : tfp_ins_apply_ad_list( $list );
}

// Publishing an issue (or a scheduled one going live), unpublishing or deleting one.
add_action( 'transition_post_status', function ( $new, $old, $post ) {
	if ( 'issues' === $post->post_type && $new !== $old && ( 'publish' === $new || 'publish' === $old ) ) {
		tfp_ins_apply_live_issue();
	}
}, 20, 3 );
add_action( 'deleted_post', function ( $post_id, $post = null ) {
	if ( $post && 'issues' === $post->post_type && 'publish' === $post->post_status ) {
		tfp_ins_apply_live_issue();
	}
}, 10, 2 );

/**
 * Saves an issue's list; applies it at once when that issue is the live one.
 * Returns [ brought back, archived ] or null when nothing changed on the site yet.
 */
function tfp_ins_save_issue_list( $issue_id, $list ) {
	$list = array_values( array_intersect( array_map( 'intval', $list ), tfp_ins_rotation_ads() ) );
	update_post_meta( $issue_id, '_tfp_issue_ads', $list );
	update_option(
		'tfp_ins_issue_saved',
		array(
			'time'  => time(),
			'issue' => $issue_id,
			'user'  => get_current_user_id(),
		),
		false
	);
	return $issue_id === tfp_ins_live_issue() ? tfp_ins_apply_ad_list( $list ) : null;
}

/**
 * Issues an ad can be added to: the live issue and the issues not yet published after it,
 * newest first.
 */
function tfp_ins_issue_choices() {
	$live = tfp_ins_live_issue();
	$date = $live ? get_post_field( 'post_date', $live ) : '';
	return array_values(
		array_filter(
			tfp_ins_recent_issues(),
			function ( $issue ) use ( $live, $date ) {
				return (int) $issue->ID === $live || ( 'publish' !== $issue->post_status && ( ! $date || $issue->post_date >= $date ) );
			}
		)
	);
}

/**
 * Issues whose lists include an ad, newest first.
 */
function tfp_ins_ad_issues( $ad_id ) {
	return array_values(
		array_filter(
			tfp_ins_recent_issues(),
			function ( $issue ) use ( $ad_id ) {
				$list = tfp_ins_issue_list( $issue->ID );
				return null !== $list && in_array( (int) $ad_id, $list, true );
			}
		)
	);
}

/**
 * Puts an ad (one in a group) into an issue's list, and into the lists already saved for
 * later issues. An issue without a list gets the list it would start from on the This issue
 * screen, plus the ad, so the other ads stay. If the issue is live the ad shows now;
 * otherwise it is kept hidden until the issue is published.
 * Returns 'live', 'waiting', or '' when the ad is in no group (issues don't apply).
 */
function tfp_ins_ad_join_issue( $ad_id, $issue_id ) {
	$ad_id    = (int) $ad_id;
	$issue_id = (int) $issue_id;
	if ( 'issues' !== get_post_type( $issue_id ) || ! in_array( $ad_id, array_map( 'intval', tfp_ins_rotation_ads() ), true ) ) {
		return '';
	}
	$date = get_post_field( 'post_date', $issue_id );
	foreach ( tfp_ins_recent_issues( 40 ) as $issue ) {
		$target = (int) $issue->ID === $issue_id;
		if ( ! $target && $issue->post_date <= $date ) {
			continue;
		}
		$list = tfp_ins_issue_list( $issue->ID );
		if ( null === $list ) {
			if ( ! $target ) {
				continue; // A later issue without a list starts from this one's anyway.
			}
			$list = tfp_ins_issue_starting_list( $issue->ID )[0];
		}
		if ( ! in_array( $ad_id, $list, true ) ) {
			$list[] = $ad_id;
			update_post_meta( $issue->ID, '_tfp_issue_ads', array_values( $list ) );
		}
	}

	$live = tfp_ins_live_issue();
	if ( $issue_id === $live ) {
		tfp_ins_set_ad_status( $ad_id, 'publish', false );
		return 'live';
	}
	$live_list = tfp_ins_issue_list( $live );
	if ( null === $live_list || ! in_array( $ad_id, $live_list, true ) ) {
		tfp_ins_set_ad_status( $ad_id, TFP_INS_ARCHIVE, false );
	}
	return 'waiting';
}

/* ------------------------------------------------------------------ */
/* Screen                                                              */
/* ------------------------------------------------------------------ */

function tfp_ins_issue_page() {
	$issues = tfp_ins_recent_issues();
	if ( ! $issues ) {
		echo '<div class="wrap"><h1>This issue</h1><p>No issues found. Create the issue first (Issues → Add New), then choose its ads here.</p></div>';
		return;
	}
	$live  = tfp_ins_live_issue();
	$issue = isset( $_GET['issue'] ) ? absint( $_GET['issue'] ) : (int) $issues[0]->ID; // phpcs:ignore WordPress.Security.NonceVerification -- choosing what to show.
	if ( 'issues' !== get_post_type( $issue ) ) {
		$issue = (int) $issues[0]->ID;
	}
	list( $ticked, $from ) = tfp_ins_issue_starting_list( $issue );

	$placements = tfp_ins_ad_placements();
	$cards      = array();
	foreach ( tfp_ins_rotation_ads() as $id ) {
		$ad          = get_post( $id );
		$advertisers = wp_get_object_terms( $id, TFP_INS_ADV, array( 'fields' => 'names' ) );
		$cards[]     = array(
			'ad'         => $ad,
			'on'         => in_array( (int) $id, $ticked, true ),
			'showing'    => 'publish' === $ad->post_status,
			'advertiser' => html_entity_decode( implode( ', ', is_array( $advertisers ) ? $advertisers : array() ), ENT_QUOTES ),
			'groups'     => wp_get_object_terms( $id, TFP_INS_GROUP, array( 'fields' => 'names' ) ),
			'posts'      => count( $placements[ $id ] ?? array() ),
		);
	}
	usort( $cards, function ( $a, $b ) {
		return array( ! $a['on'], strtolower( $a['advertiser'] ), strtolower( $a['ad']->post_title ) ) <=> array( ! $b['on'], strtolower( $b['advertiser'] ), strtolower( $b['ad']->post_title ) );
	} );
	$posts_only = get_posts(
		array(
			'post_type'   => TFP_INS_AD,
			'post_status' => array( 'publish', TFP_INS_ARCHIVE ),
			'numberposts' => -1,
			'orderby'     => 'title',
			'order'       => 'ASC',
			'tax_query'   => array(
				array(
					'taxonomy' => TFP_INS_GROUP,
					'operator' => 'NOT EXISTS',
				),
			),
		)
	);
	$title = function ( $id ) {
		return html_entity_decode( get_the_title( $id ), ENT_QUOTES );
	};
	?>
	<div class="wrap tfp-issue">
		<h1 class="wp-heading-inline">This issue</h1>
		<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . TFP_INS_AD . '&tfp_issue=' . $issue ) ); ?>" class="page-title-action">Add ad for this issue</a>
		<hr class="wp-header-end">
		<?php
		if ( isset( $_GET['tfp_saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- display only.
			if ( isset( $_GET['restored'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				printf(
					'<div class="notice notice-success is-dismissible"><p>Saved and showing now: %s brought back, %s archived.</p></div>',
					esc_html( sprintf( _n( '%s ad', '%s ads', absint( $_GET['restored'] ) ), number_format_i18n( absint( $_GET['restored'] ) ) ) ), // phpcs:ignore WordPress.Security.NonceVerification
					esc_html( sprintf( _n( '%s ad', '%s ads', absint( $_GET['archived'] ?? 0 ) ), number_format_i18n( absint( $_GET['archived'] ?? 0 ) ) ) ) // phpcs:ignore WordPress.Security.NonceVerification
				);
			} else {
				echo '<div class="notice notice-success is-dismissible"><p>Saved. Nothing changes on the site until ' . esc_html( $title( $issue ) ) . ' is published; then these ads replace the current ones.</p></div>';
			}
		}
		?>
		<form method="get" class="tfp-issue__pick">
			<input type="hidden" name="page" value="tfp-insights-issue">
			<label for="tfp-issue-for"><strong>Issue</strong></label>
			<select id="tfp-issue-for" name="issue" onchange="this.form.submit()">
				<?php foreach ( $issues as $i ) : ?>
					<option value="<?php echo (int) $i->ID; ?>" <?php selected( $issue, (int) $i->ID ); ?>><?php echo esc_html( $title( $i->ID ) . ( 'publish' === $i->post_status ? ( (int) $i->ID === $live ? ' (live now)' : '' ) : ' (' . $i->post_status . ')' ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<noscript><?php submit_button( 'Show', 'secondary', '', false ); ?></noscript>
		</form>

		<p class="tfp-intro">
			<?php if ( $issue === $live ) : ?>
				<strong><?php echo esc_html( $title( $issue ) ); ?> is the live issue:</strong> saving changes the ads on the site straight away.
			<?php else : ?>
				<strong><?php echo esc_html( $title( $issue ) ); ?> is not published yet:</strong> saving changes nothing on the site. When it is published, the ads ticked here replace the current ones in every position (sidebar, banners, directory, Our Advertisers).
			<?php endif; ?>
			<?php if ( $from ) : ?>
				<br>Ticked to start with: the ads of <?php echo esc_html( $title( $from ) ); ?>. Untick the advertisers who aren't in this issue and tick the new ones.
			<?php elseif ( null === tfp_ins_issue_list( $issue ) ) : ?>
				<br>Ticked to start with: the ads showing now.
			<?php endif; ?>
		</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="tfp_ins_issue_save">
			<input type="hidden" name="issue" value="<?php echo (int) $issue; ?>">
			<?php wp_nonce_field( 'tfp_ins_issue_save', 'tfp_ins_issue_nonce' ); ?>

			<div class="tfp-issue__bar">
				<label for="tfp-issue-filter" class="screen-reader-text">Find an ad</label>
				<input type="search" id="tfp-issue-filter" placeholder="Find an ad or advertiser" class="regular-text">
				<span class="tfp-issue__count" aria-live="polite"></span>
				<?php submit_button( 'Save for ' . $title( $issue ), 'primary', 'submit', false ); ?>
			</div>

			<div class="tfp-issue__grid">
				<?php foreach ( $cards as $c ) : $ad = $c['ad']; ?>
					<label class="tfp-issue__card<?php echo $c['on'] ? ' is-on' : ''; ?>" data-find="<?php echo esc_attr( strtolower( $ad->post_title . ' ' . $c['advertiser'] ) ); ?>">
						<input type="checkbox" name="show[]" value="<?php echo (int) $ad->ID; ?>" <?php checked( $c['on'] ); ?>>
						<span class="tfp-issue__img"><?php echo get_the_post_thumbnail( $ad->ID, 'medium', array( 'loading' => 'lazy', 'alt' => '' ) ) ?: '<em>No image</em>'; ?></span>
						<span class="tfp-issue__title"><?php echo esc_html( $title( $ad->ID ) ); ?></span>
						<span class="tfp-issue__meta"><?php echo esc_html( $c['advertiser'] ?: 'No advertiser' ); ?></span>
						<span class="tfp-issue__meta"><?php echo esc_html( html_entity_decode( implode( ', ', (array) $c['groups'] ), ENT_QUOTES ) ); ?></span>
						<span class="tfp-issue__meta"><?php echo $c['showing'] ? 'Showing now' : 'Not showing now'; ?> · <a href="<?php echo esc_url( get_edit_post_link( $ad->ID ) ); ?>">Edit</a></span>
					</label>
				<?php endforeach; ?>
			</div>
			<p><?php submit_button( 'Save for ' . $title( $issue ), 'primary', 'submit', false ); ?></p>
		</form>

		<?php if ( $posts_only ) : ?>
			<details class="tfp-issue__posts-only">
				<summary>Ads in posts only (<?php echo esc_html( number_format_i18n( count( $posts_only ) ) ); ?>): not part of any issue</summary>
				<p class="description">These ads are in no group, so they show only in the posts they are placed in, whatever the issue. To run one in the sidebar or directory, open it and tick a group; it then appears above.</p>
				<ul>
					<?php foreach ( $posts_only as $ad ) : ?>
						<li><a href="<?php echo esc_url( get_edit_post_link( $ad->ID ) ); ?>"><?php echo esc_html( $title( $ad->ID ) ); ?></a> <span class="description"><?php echo esc_html( sprintf( _n( 'in %s post', 'in %s posts', count( $placements[ $ad->ID ] ?? array() ) ), number_format_i18n( count( $placements[ $ad->ID ] ?? array() ) ) ) ); ?></span></li>
					<?php endforeach; ?>
				</ul>
			</details>
		<?php endif; ?>
	</div>
	<script>
	( function () {
		var cards = document.querySelectorAll( '.tfp-issue__card' );
		var count = document.querySelector( '.tfp-issue__count' );
		function update() {
			var on = 0;
			cards.forEach( function ( card ) {
				var box = card.querySelector( 'input[type=checkbox]' );
				card.classList.toggle( 'is-on', box.checked );
				on += box.checked ? 1 : 0;
			} );
			count.textContent = on + ' ads in this issue';
		}
		document.addEventListener( 'change', function ( e ) {
			if ( e.target.matches( '.tfp-issue__card input[type=checkbox]' ) ) {
				update();
			}
		} );
		document.getElementById( 'tfp-issue-filter' ).addEventListener( 'input', function () {
			var q = this.value.trim().toLowerCase();
			cards.forEach( function ( card ) {
				card.hidden = q && card.getAttribute( 'data-find' ).indexOf( q ) === -1;
			} );
		} );
		update();
	} )();
	</script>
	<?php
}

add_action( 'admin_post_tfp_ins_issue_save', function () {
	check_admin_referer( 'tfp_ins_issue_save', 'tfp_ins_issue_nonce' );
	if ( ! current_user_can( TFP_INS_REPORT_CAP ) ) {
		wp_die( 'Not allowed.' );
	}
	$issue = isset( $_POST['issue'] ) ? absint( $_POST['issue'] ) : 0;
	if ( 'issues' !== get_post_type( $issue ) ) {
		wp_die( 'Choose an issue.' );
	}
	$result = tfp_ins_save_issue_list( $issue, isset( $_POST['show'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['show'] ) ) : array() );
	$args   = array(
		'page'      => 'tfp-insights-issue',
		'issue'     => $issue,
		'tfp_saved' => 1,
	);
	if ( null !== $result ) {
		$args['restored'] = $result[0];
		$args['archived'] = $result[1];
	}
	wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
	exit;
} );

/* ------------------------------------------------------------------ */
/* Linking articles to a draft issue (JetEngine relations)             */
/* ------------------------------------------------------------------ */

// JetEngine's relation picker lists only published items: also list drafts, so articles
// can be linked to an issue (and an issue to draft articles) before either is published.
add_filter( 'jet-engine/relations/types/posts/get-items/post-statuses', function ( $statuses, $object_name ) {
	if ( in_array( $object_name, array( 'issues', 'post' ), true ) ) {
		$statuses = array_unique( array_merge( (array) $statuses, array( 'publish', 'future', 'draft', 'pending' ) ) );
	}
	return $statuses;
}, 10, 2 );

add_filter( 'jet-engine/relations/types/posts/get-items', function ( $items, $object_name ) {
	if ( ! in_array( $object_name, array( 'issues', 'post' ), true ) ) {
		return $items;
	}
	foreach ( $items as &$item ) {
		$status = get_post_status( (int) $item['value'] );
		if ( $status && 'publish' !== $status ) {
			$item['label'] .= ' (' . ( 'future' === $status ? 'scheduled' : $status ) . ')';
		}
	}
	return $items;
}, 10, 2 );
