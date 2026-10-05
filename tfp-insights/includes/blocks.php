<?php
/**
 * Editor blocks: "Ad / sponsor" (at the bottom of every post: the post's sponsor, and the ad
 * artwork if there is any, kept there for good) and "Ad group" (a rotation or stack).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', function () {
	wp_register_script(
		'tfp-insights-blocks',
		TFP_INS_URL . 'assets/blocks.js',
		array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-data', 'wp-core-data', 'wp-server-side-render', 'wp-dom-ready' ),
		TFP_INS_VERSION,
		true
	);

	register_block_type(
		'tfp/ad',
		array(
			'api_version'     => 3,
			'title'           => 'Ad / sponsor',
			'category'        => 'widgets',
			'icon'            => 'megaphone',
			'editor_script'   => 'tfp-insights-blocks',
			'attributes'      => array(
				'id'    => array(
					'type'    => 'number',
					'default' => 0,
				),
				'align' => array(
					'type'    => 'string',
					'default' => 'center',
				),
				// The ad's image when the post was published; the post keeps it if the ad's image is replaced.
				'image'   => array(
					'type'    => 'number',
					'default' => 0,
				),
				// The post's sponsor when there is no ad artwork (an advertiser term id). With an ad,
				// the sponsor is the ad's advertiser.
				'sponsor' => array(
					'type'    => 'number',
					'default' => 0,
				),
				// Chosen on editorial posts: no sponsor.
				'none'    => array(
					'type'    => 'boolean',
					'default' => false,
				),
				// Widest the ad shows (px); 0 = the article's full width.
				'width'   => array(
					'type'    => 'number',
					'default' => TFP_INS_AD_WIDTH,
				),
			),
			'uses_context'    => array( 'postId' ),
			'render_callback' => function ( $attrs, $content = '', $block = null ) {
				return tfp_ins_render_ad(
					(int) $attrs['id'],
					array(
						'align'  => $attrs['align'],
						'placed' => true,
						'image'  => (int) $attrs['image'],
						'host'   => (int) ( $block && isset( $block->context['postId'] ) ? $block->context['postId'] : get_the_ID() ),
						'width'  => (int) $attrs['width'],
					)
				);
			},
		)
	);

	register_block_type(
		'tfp/ad-group',
		array(
			'api_version'     => 3,
			'title'           => 'Ad group',
			'category'        => 'widgets',
			'icon'            => 'images-alt2',
			'editor_script'   => 'tfp-insights-blocks',
			'attributes'      => array(
				'group'    => array(
					'type'    => 'string',
					'default' => '',
				),
				'display'  => array(
					'type'    => 'string',
					'default' => 'slider',
				),
				'interval' => array(
					'type'    => 'number',
					'default' => 6,
				),
				'align'    => array(
					'type'    => 'string',
					'default' => 'center',
				),
			),
			'render_callback' => function ( $attrs ) {
				return tfp_ins_render_group( $attrs['group'], $attrs['display'], $attrs['interval'], 0, $attrs['align'] );
			},
		)
	);
} );
