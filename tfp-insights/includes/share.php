<?php
/**
 * Advertiser share links: a private, read-only report page an advertiser can
 * open without logging in, at /?tfp-report=<secret>. Turning the link off (or
 * making a new one) stops the old address working at once.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function tfp_ins_share_url( $term_id ) {
	$token = (string) get_term_meta( $term_id, 'tfp_share_token', true );
	return $token ? add_query_arg( 'tfp-report', $token, home_url( '/' ) ) : '';
}

function tfp_ins_share_controls( $term_id, $from, $to ) {
	$url  = tfp_ins_share_url( $term_id );
	$post = function ( $do, $label, $class = 'button' ) use ( $term_id, $from, $to ) {
		$href = wp_nonce_url(
			admin_url( 'admin-post.php?action=tfp_ins_share&do=' . $do . '&id=' . $term_id . '&from=' . $from . '&to=' . $to ),
			'tfp_ins_share_' . $term_id
		);
		return '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $href ) . '">' . esc_html( $label ) . '</a>';
	};

	echo '<div class="tfp-share">';
	if ( $url ) {
		$month = add_query_arg(
			array(
				'from' => $from,
				'to'   => $to,
			),
			$url
		);
		echo '<p><strong>Share link</strong> (anyone with it can see this advertiser\'s report, nothing else):</p>';
		echo '<p><input type="text" readonly class="large-text code" value="' . esc_attr( $url ) . '" onclick="this.select()"></p>';
		echo '<p class="description">The link opens on the last 30 days, and the advertiser can pick other dates. <a href="' . esc_url( $month ) . '" target="_blank" rel="noopener">Open it for the dates shown here ↗</a></p>';
		echo '<p>' . $post( 'new', 'Make a new link (old one stops working)' ) . ' ' . $post( 'off', 'Turn off sharing', 'button-link-delete' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	} else {
		echo '<p>' . $post( 'new', 'Create a share link for this advertiser' ) . ' <span class="description">A private link to a read-only page with this report, for sending to the advertiser.</span></p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	echo '</div>';
}

add_action( 'admin_post_tfp_ins_share', function () {
	$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	check_admin_referer( 'tfp_ins_share_' . $id );
	if ( ! current_user_can( TFP_INS_REPORT_CAP ) || ! term_exists( $id, TFP_INS_ADV ) ) {
		wp_die( 'Not allowed.' );
	}
	if ( isset( $_GET['do'] ) && 'off' === $_GET['do'] ) {
		delete_term_meta( $id, 'tfp_share_token' );
	} else {
		update_term_meta( $id, 'tfp_share_token', wp_generate_password( 32, false ) );
	}
	wp_safe_redirect(
		tfp_ins_report_url(
			array(
				'view' => 'advertiser',
				'id'   => $id,
				'from' => isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : null,
				'to'   => isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : null,
			)
		)
	);
	exit;
} );

function tfp_ins_term_for_token( $token ) {
	if ( ! is_string( $token ) || ! preg_match( '/^[A-Za-z0-9]{32}$/', $token ) ) {
		return 0;
	}
	$terms = get_terms(
		array(
			'taxonomy'   => TFP_INS_ADV,
			'hide_empty' => false,
			'fields'     => 'ids',
			'meta_key'   => 'tfp_share_token',
			'meta_value' => $token,
		)
	);
	return is_array( $terms ) && $terms ? (int) $terms[0] : 0;
}

add_action( 'template_redirect', function () {
	if ( ! isset( $_GET['tfp-report'] ) ) {
		return;
	}
	$term_id = tfp_ins_term_for_token( sanitize_text_field( wp_unslash( $_GET['tfp-report'] ) ) );
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow' );
	header( 'Referrer-Policy: no-referrer' );

	if ( ! $term_id ) {
		status_header( 404 );
		tfp_ins_public_page( 'Report not found', '<p>This report link is not active. Please ask The Fishing Paper for a new link.</p>' );
	}

	list( $from, $to ) = tfp_ins_request_range();
	$data              = tfp_ins_build_view( 'advertiser', $term_id, $from, $to, true );
	$token             = sanitize_text_field( wp_unslash( $_GET['tfp-report'] ) );

	$form = '<form class="tfp-range" method="get"><input type="hidden" name="tfp-report" value="' . esc_attr( $token ) . '">'
		. '<label>From <input type="date" name="from" value="' . esc_attr( $from ) . '"></label> <label>to <input type="date" name="to" value="' . esc_attr( $to ) . '"></label> <button>Show</button><span class="tfp-presets">';
	foreach ( tfp_ins_range_presets() as $label => $range ) {
		$form .= '<a href="' . esc_url(
			add_query_arg(
				array(
					'tfp-report' => $token,
					'from'       => $range[0],
					'to'         => $range[1],
				),
				home_url( '/' )
			)
		) . '"' . ( array( $from, $to ) === $range ? ' class="current"' : '' ) . '>' . esc_html( $label ) . '</a>';
	}
	$form .= '</span></form>';

	$intro = '<p class="tfp-intro">Readers of <a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( get_bloginfo( 'name' ) ) . '</a> sent to you, '
		. esc_html( wp_date( 'j F Y', strtotime( $from . ' 12:00 UTC' ), new DateTimeZone( 'UTC' ) ) ) . ' to ' . esc_html( wp_date( 'j F Y', strtotime( $to . ' 12:00 UTC' ), new DateTimeZone( 'UTC' ) ) )
		. '. A visit is a click on your ad or on a link to your website. An ad view is counted when at least half the ad (or half the screen, for ads taller than the screen) has been showing for a second. Staff visits and known bots are not counted.</p>';

	tfp_ins_public_page( $data['title'], $intro . $form . tfp_ins_render_view( $data ) );
}, 0 );

function tfp_ins_public_page( $title, $body ) {
	$css = file_get_contents( TFP_INS_DIR . 'assets/admin.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $title . ' – ' . get_bloginfo( 'name' ) ); ?></title>
<style>
body { margin: 0; background: #f4f5f7; color: #1d2327; font: 15px/1.5 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
.tfp-public { max-width: 1000px; margin: 0 auto; padding: 24px 16px 48px; }
.tfp-public h1 { margin: 0 0 4px; font-size: 26px; }
.tfp-public h2 { font-size: 18px; margin: 28px 0 8px; }
.tfp-public a { color: #135e96; }
.tfp-public table { width: 100%; border-collapse: collapse; background: #fff; border: 1px solid #dcdcde; }
.tfp-public th, .tfp-public td { text-align: left; padding: 8px 10px; border-bottom: 1px solid #eee; vertical-align: top; word-break: break-word; }
.tfp-public button { padding: 4px 12px; }
@media print { .tfp-range { display: none; } body { background: #fff; } }
<?php echo $css; // phpcs:ignore WordPress.Security.EscapeOutput -- plugin's own stylesheet. ?>
</style>
</head>
<body><main class="tfp-public">
<p class="tfp-brand"><?php echo esc_html( get_bloginfo( 'name' ) ); ?> · Advertiser report</p>
<h1><?php echo esc_html( $title ); ?></h1>
	<?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped while building. ?>
</main></body>
</html>
	<?php
	exit;
}
