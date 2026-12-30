<?php
/**
 * [potw_guide file="general-editing|specific-editing"]: Dan's website guides.
 *
 * The guides themselves are in guides-html.php (over 1 MB, with the screenshots). It
 * is only read when a guide is shown, so updating it can never affect other pages.
 *
 * @package potw-fse
 */

defined( 'ABSPATH' ) || exit;

function potw_guide_shortcode( $atts = array() ) {
	$atts = shortcode_atts( array( 'file' => '' ), $atts, 'potw_guide' );
	try {
		require_once __DIR__ . '/guides-html.php';
		switch ( $atts['file'] ) {
			case 'general-editing':
				return potw_guide_general_editing_html();
			case 'specific-editing':
				return potw_guide_specific_editing_html();
		}
	} catch ( Error $e ) {
		return '<p>This guide is being updated. Please try again in a minute.</p>'; // file half uploaded.
	}
	return '';
}
add_shortcode( 'potw_guide', 'potw_guide_shortcode' );
