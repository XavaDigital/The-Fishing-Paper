<?php
/**
 * Local test site only: a stand-in for the live site's JetEngine "issues" post type,
 * so TFP Insights' issue-tied ads can be tested here.
 */
add_action( 'init', function () {
	if ( ! post_type_exists( 'issues' ) ) {
		register_post_type(
			'issues',
			array(
				'label'        => 'Issues',
				'public'       => true,
				'show_ui'      => true,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor', 'thumbnail' ),
			)
		);
	}
} );
