<?php
/**
 * Plugin Name: TFP Hide PAFE Google Sheets Keys
 * Description: Stops Piotnet Addons for Elementor (PAFE) printing the Google Sheets client ID, client secret and refresh token into the HTML of every page that shows a signup form. PAFE Form Builder still writes each signup to the sheet from the server, using the keys stored in the database.
 * Version: 1.0.0
 * Author: Xava Digital
 *
 * Install as a must-use plugin: copy this file to wp-content/mu-plugins/.
 *
 * Why: PAFE's "Form Google Sheets Connector" adds data-pafe-form-google-sheets-connector-*
 * attributes to the form widget's wrapper so its browser script can call the Google
 * Sheets API directly. That publishes the OAuth client secret and a refresh token with
 * full Google Sheets access to every visitor (Google flagged it in December 2026).
 * The browser script only runs for forms built with a <form> element (Elementor Pro's
 * Form widget). PAFE Form Builder forms have none, and PAFE's own AJAX submit handler
 * (inc/ajax-form-builder.php) writes the row server-side, so removing the attributes
 * changes nothing for them.
 *
 * Side effect: an Elementor Pro Form widget with the connector switched on would no
 * longer write to Google Sheets. None exist on the site (December 2026); use a
 * PAFE Form Builder form or a server-side webhook instead of re-enabling the leak.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'elementor/frontend/widget/before_render',
	function ( $element ) {
		foreach ( array( '', '-clid', '-clis', '-rtok', '-field-list', '-tab' ) as $suffix ) {
			$element->remove_render_attribute( '_wrapper', 'data-pafe-form-google-sheets-connector' . $suffix );
		}
	},
	20 // PAFE adds the attributes at priority 10.
);
