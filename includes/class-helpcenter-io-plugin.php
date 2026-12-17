<?php
/**
 * Wires the plugin's parts into WordPress.
 *
 * @package HelpCenterIO
 */

defined( 'ABSPATH' ) || exit;

final class HelpCenter_IO_Plugin {

	public static function boot(): void {
		HelpCenter_IO_Frontend::register();
		HelpCenter_IO_Faq::register();
		HelpCenter_IO_Sso::register();
		HelpCenter_IO_Rest::register();
		HelpCenter_IO_Subfolder::register();
		HelpCenter_IO_Proxy::register();

		if ( is_admin() ) {
			HelpCenter_IO_Admin::register();
		}
	}

	/**
	 * A deactivated plugin no longer serves the help center, so it stops
	 * reading its state too. Activating it again resumes both.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( HelpCenter_IO_Subfolder::REFRESH_HOOK );
	}
}
