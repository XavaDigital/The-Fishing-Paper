<?php
// Local test site only: images come from the live site.
add_filter( 'upload_dir', function ( $dirs ) {
	$dirs['baseurl'] = 'https://thefishingpaper.co.nz/wp-content/uploads';
	$dirs['url']     = $dirs['baseurl'] . $dirs['subdir'];
	return $dirs;
} );
