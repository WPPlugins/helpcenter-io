<?php
/**
 * Removes everything the plugin stored when it is deleted.
 *
 * @package HelpCenterIO
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Forget this site's HelpCenter.io settings, credentials, subfolder hosting and cached sections.
 */
function helpcenter_io_uninstall_site(): void {
	global $wpdb;

	foreach ( array( 'helpcenter_io_settings', 'helpcenter_io_api_key', 'helpcenter_io_sso_secret', 'helpcenter_io_connection', 'helpcenter_io_subfolder', 'helpcenter_io_subfolder_secret', 'helpcenter_io_subfolder_check' ) as $option ) {
		delete_option( $option );
	}

	wp_clear_scheduled_hook( 'helpcenter_io_subfolder_refresh' );

	delete_transient( 'helpcenter_io_faq_sections' );

	// Cached FAQ sections are keyed by section and language, so they cannot be
	// listed by name. They expire within six hours wherever this misses them.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off cleanup on uninstall.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_helpcenter_io_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_helpcenter_io_' ) . '%'
		)
	);
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $helpcenter_io_site_id ) {
		switch_to_blog( (int) $helpcenter_io_site_id );
		helpcenter_io_uninstall_site();
		restore_current_blog();
	}
} else {
	helpcenter_io_uninstall_site();
}
