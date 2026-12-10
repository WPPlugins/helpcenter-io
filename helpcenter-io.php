<?php
/**
 * Plugin Name:       HelpCenter.io – Smart Widget & FAQ Sections
 * Plugin URI:        https://helpcenter.io/product/smart-widget
 * Description:       Add the HelpCenter.io smart widget to your site and embed FAQ sections in any page, in a few clicks.
 * Version:           1.0.1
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

define( 'HELPCENTER_IO_VERSION', '1.0.1' );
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
require_once HELPCENTER_IO_DIR . 'includes/class-helpcenter-io-admin.php';
require_once HELPCENTER_IO_DIR . 'includes/class-helpcenter-io-plugin.php';

HelpCenter_IO_Plugin::boot();
