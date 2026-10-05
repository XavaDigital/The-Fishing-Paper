<?php
/**
 * Plugin Name: TFP Comment Guard
 * Description: Blocks automated comment spam on the standard WordPress comment form with a honeypot field, a JavaScript-set key and a minimum time before submit. No external service, no captcha. Also closes trackbacks and pingbacks.
 * Version: 1.0.0
 * Author: Xava Digital
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const TFP_CG_HONEYPOT    = 'tfp_topic';
const TFP_CG_KEY_FIELD   = 'tfp_key';
const TFP_CG_TIME_FIELD  = 'tfp_elapsed';
const TFP_CG_STATS       = 'tfp_comment_guard_stats';
const TFP_CG_MIN_SECONDS = 3;

/**
 * The value the form's script must send back. It is the same on every page
 * load, so full-page caching (Cloudflare, Varnish, Breeze) cannot serve a
 * stale one.
 */
function tfp_cg_key() {
	return substr( hash_hmac( 'sha256', 'tfp-comment-guard|' . home_url(), wp_salt( 'nonce' ) ), 0, 24 );
}

/**
 * Honeypot field and the script that sets the key, printed inside the comment form.
 */
function tfp_cg_form_fields() {
	if ( is_user_logged_in() ) {
		return;
	}

	$key = str_split( tfp_cg_key(), 12 );
	?>
	<p class="tfp-cg-field" aria-hidden="true" style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden;">
		<label for="tfp-cg-topic">Leave this field empty</label>
		<input type="text" name="<?php echo esc_attr( TFP_CG_HONEYPOT ); ?>" id="tfp-cg-topic" value="" tabindex="-1" autocomplete="off" />
	</p>
	<noscript><p class="tfp-cg-noscript">Please enable JavaScript in your browser to post a comment.</p></noscript>
	<script>
	(function () {
		var hp = document.getElementById('tfp-cg-topic'), form = hp && hp.form;
		if (!form) { return; }
		var start = Date.now(), key = <?php echo wp_json_encode( $key ); ?>.join('');
		function field(name) {
			var el = form.querySelector('input[name="' + name + '"]');
			if (!el) {
				el = document.createElement('input');
				el.type = 'hidden';
				el.name = name;
				form.appendChild(el);
			}
			return el;
		}
		function stamp() {
			field(<?php echo wp_json_encode( TFP_CG_KEY_FIELD ); ?>).value = key;
			field(<?php echo wp_json_encode( TFP_CG_TIME_FIELD ); ?>).value = String(Date.now() - start);
		}
		['focusin', 'input', 'keydown', 'pointerdown', 'touchstart', 'submit'].forEach(function (type) {
			form.addEventListener(type, stamp, { passive: true });
		});
	})();
	</script>
	<?php
}
add_action( 'comment_form', 'tfp_cg_form_fields' );

/**
 * Why a submission looks automated, or '' when it passes.
 */
function tfp_cg_failure_reason() {
	if ( isset( $_POST[ TFP_CG_HONEYPOT ] ) && '' !== trim( (string) wp_unslash( $_POST[ TFP_CG_HONEYPOT ] ) ) ) {
		return 'honeypot';
	}

	$key = isset( $_POST[ TFP_CG_KEY_FIELD ] ) ? (string) wp_unslash( $_POST[ TFP_CG_KEY_FIELD ] ) : '';
	if ( ! hash_equals( tfp_cg_key(), $key ) ) {
		return 'no_key';
	}

	$elapsed = isset( $_POST[ TFP_CG_TIME_FIELD ] ) ? absint( $_POST[ TFP_CG_TIME_FIELD ] ) : 0;
	if ( $elapsed < TFP_CG_MIN_SECONDS * 1000 ) {
		return 'too_fast';
	}

	return '';
}

function tfp_cg_count_block( $reason ) {
	$stats = get_option( TFP_CG_STATS );
	if ( ! is_array( $stats ) ) {
		$stats = array(
			'since'   => time(),
			'total'   => 0,
			'reasons' => array(),
		);
	}

	$stats['total']++;
	$stats['reasons'][ $reason ] = ( $stats['reasons'][ $reason ] ?? 0 ) + 1;
	$stats['last']               = time();

	update_option( TFP_CG_STATS, $stats, false );
}

/**
 * Rejects anonymous comments that fail the checks, before anything is stored.
 * Logged-in users (staff replying from the dashboard) and non-comment types
 * are left alone.
 */
function tfp_cg_check_comment( $commentdata ) {
	$type = $commentdata['comment_type'] ?? '';

	if ( is_user_logged_in() || ! in_array( $type, array( '', 'comment' ), true ) ) {
		return $commentdata;
	}
	if ( ( defined( 'WP_CLI' ) && WP_CLI ) || defined( 'WP_IMPORTING' ) ) {
		return $commentdata;
	}

	$reason = tfp_cg_failure_reason();
	if ( '' === $reason ) {
		return $commentdata;
	}

	tfp_cg_count_block( $reason );

	wp_die(
		'<p>Sorry, your comment could not be posted because it looked automated.</p><p>Please go back, wait a few seconds and try again. If this keeps happening, check that JavaScript is enabled in your browser.</p>',
		'Comment not posted',
		array(
			'response'  => 403,
			'back_link' => true,
		)
	);
}
add_filter( 'preprocess_comment', 'tfp_cg_check_comment', 1 );

// Trackbacks and pingbacks never go through the comment form, so the checks above cannot cover them.
add_filter( 'pings_open', '__return_false', 20 );

/**
 * Blocked-submission count on the Comments screen.
 */
function tfp_cg_admin_notice() {
	$screen = get_current_screen();
	if ( ! $screen || 'edit-comments' !== $screen->id ) {
		return;
	}

	$stats = get_option( TFP_CG_STATS );
	if ( ! is_array( $stats ) || empty( $stats['total'] ) ) {
		echo '<div class="notice notice-info"><p>Comment Guard is active. No automated comment submissions blocked yet.</p></div>';
		return;
	}

	$labels = array(
		'honeypot' => 'filled the hidden field',
		'no_key'   => 'did not run the form script',
		'too_fast' => 'submitted in under ' . TFP_CG_MIN_SECONDS . ' seconds',
	);
	$parts  = array();
	foreach ( $stats['reasons'] as $reason => $count ) {
		$parts[] = number_format_i18n( $count ) . ' ' . ( $labels[ $reason ] ?? $reason );
	}

	printf(
		'<div class="notice notice-info"><p>Comment Guard has blocked %1$s automated comment submissions since %2$s (%3$s).</p></div>',
		esc_html( number_format_i18n( $stats['total'] ) ),
		esc_html( wp_date( get_option( 'date_format' ), $stats['since'] ) ),
		esc_html( implode( ', ', $parts ) )
	);
}
add_action( 'admin_notices', 'tfp_cg_admin_notice' );
