<?php
/**
 * Editor script dependencies (no build step: plain JavaScript using WordPress globals).
 *
 * @package BibleVersePreviews
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'dependencies' => array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ),
	'version'      => '1.0.0',
);
