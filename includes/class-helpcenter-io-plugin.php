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

		if ( is_admin() ) {
			HelpCenter_IO_Admin::register();
		}
	}
}
