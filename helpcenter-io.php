<?php
/**
 * Plugin Name:       HelpCenter.io – Smart Widget & FAQ Sections
 * Plugin URI:        https://helpcenter.io/product/smart-widget
 * Description:       Add the HelpCenter.io smart widget, embed FAQ sections in any page, and serve your help center at a path of your site.
 * Version:           1.1.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            HelpCenter.io
 * Author URI:        https://helpcenter.io
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       helpcenter-io
 * Domain Path:       /languages
 *
 * @package HelpCenterIO
 */

defined( 'ABSPATH' ) || exit;

define( 'HELPCENTER_IO_VERSION', '1.1.0' );
define( 'HELPCENTER_IO_FILE', __FILE__ );
define( 'HELPCENTER_IO_DIR', plugin_dir_path( __FILE__ ) );
define( 'HELPCENTER_IO_URL', plugin_dir_url( __FILE__ ) );

require_once HELPCENTER_IO_DIR . 'includes/class-helpcenter-io-environment.php';
require_once HELPCENTER_IO_DIR . 'includes/class-helpcenter-io-hosts.php';
require_once HELPCENTER_IO_DIR . 'includes/class-helpcenter-io-locale.php';
require_once HELPCENTER_IO_DIR . 'includes/class-helpcenter-io-jwt.php';
require_once HELPCENTER_IO_DIR . 'includes/class-helpcenter-io-settings.php';
require_once HELPCENTER_IO_DIR . 'includes/class-helpcenter-io-api.php';
require_once HELPCENTER_IO_DIR . 'includes/class-helpcenter-io-connection.php';
require_once HELPCENTER_IO_DIR . 'includes/class-helpcenter-io-frontend.php';
require_once HELPCENTER_IO_DIR . 'includes/class-helpcenter-io-faq.php';
require_once HELPCENTER_IO_DIR . 'includes/class-helpcenter-io-sso.php';
require_once HELPCENTER_IO_DIR . 'includes/class-helpcenter-io-rest.php';
require_once HELPCENTER_IO_DIR . 'includes/class-helpcenter-io-subfolder.php';
require_once HELPCENTER_IO_DIR . 'includes/class-helpcenter-io-proxy.php';
require_once HELPCENTER_IO_DIR . 'includes/class-helpcenter-io-admin.php';
require_once HELPCENTER_IO_DIR . 'includes/class-helpcenter-io-plugin.php';

register_deactivation_hook( __FILE__, array( 'HelpCenter_IO_Plugin', 'deactivate' ) );

HelpCenter_IO_Plugin::boot();
