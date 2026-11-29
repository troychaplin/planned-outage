<?php
/**
 * Plugin Name:       Planned Outage for Block Themes
 * Description:       Simple maintenance mode for block themes. Activate, customize the Maintenance template in the Site Editor, and switch it on or schedule it.
 * Requires at least: 6.7
 * Requires PHP:      7.3
 * Version:           2.0.0
 * Author:            Troy Chaplin
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       planned-outage
 *
 * @package Planned_Outage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'POBT_VERSION', '2.0.0' );
define( 'POBT_FILE', __FILE__ );
define( 'POBT_DIR', plugin_dir_path( __FILE__ ) );

require_once POBT_DIR . 'includes/class-pobt-schedule.php';
require_once POBT_DIR . 'includes/class-pobt-settings.php';
require_once POBT_DIR . 'includes/class-pobt-upgrade.php';
require_once POBT_DIR . 'includes/class-pobt-cache.php';
require_once POBT_DIR . 'includes/class-pobt-option-hooks.php';
require_once POBT_DIR . 'includes/class-pobt-bots.php';
require_once POBT_DIR . 'includes/class-pobt-frontend.php';
require_once POBT_DIR . 'includes/class-pobt-rest.php';
require_once POBT_DIR . 'includes/class-pobt-abilities.php';
require_once POBT_DIR . 'includes/class-pobt-admin.php';
require_once POBT_DIR . 'includes/class-pobt-plugin.php';

add_action( 'plugins_loaded', array( 'Pobt_Plugin', 'boot' ) );

register_deactivation_hook( __FILE__, array( 'Pobt_Plugin', 'deactivate' ) );
register_uninstall_hook( __FILE__, array( 'Pobt_Plugin', 'uninstall' ) );
