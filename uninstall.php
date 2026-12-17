<?php
/**
 * Uninstall: remove the plugin's settings, per-post switches and cached content (every site on a multisite network).
 *
 * @package BibleVersePreviews
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove this site's data.
 */
function swbvp_uninstall_site() {
	global $wpdb;
	delete_option( 'swbvp_settings' );
	delete_option( 'swbvp_notice_done' );
	delete_post_meta_by_key( '_swbvp_disable' );
	$like  = $wpdb->esc_like( '_transient_swbvp_' ) . '%';
	$like2 = $wpdb->esc_like( '_transient_timeout_swbvp_' ) . '%';
	// Direct query: transients are keyed by content hash, so there is no list of names to delete one by one.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $like, $like2 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	delete_option( 'widget_swbvp_readings' );
}

if ( is_multisite() ) {
	$swbvp_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $swbvp_sites as $swbvp_site ) {
		switch_to_blog( $swbvp_site );
		swbvp_uninstall_site();
		restore_current_blog();
	}
} else {
	swbvp_uninstall_site();
}
