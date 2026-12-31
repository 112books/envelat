<?php
/**
 * Plugin Name:       Envelat – Events and Venue Management
 * Description:       Events calendar for venues and cultural organisations, with repeating events, RSS and iCal.
 * Version:           1.2.1
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            LinuxBCN.com
 * Author URI:        https://linuxbcn.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       envelat
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'ENVELAT_VERSION', '1.2.1' );
define( 'ENVELAT_FILE', __FILE__ );
define( 'ENVELAT_DIR', plugin_dir_path( __FILE__ ) );

foreach ( array( 'data', 'venues', 'recurrence', 'calendars', 'holidays', 'ics', 'query', 'editor', 'feeds', 'reach', 'views', 'setup', 'import-tec', 'promo', 'spaces', 'weather', 'weather-sources', 'icons', 'setup-venues', 'help', 'phone', 'extras', 'visitor', 'share', 'dashboard', 'admin-look' ) as $envelat_file ) {
	require_once ENVELAT_DIR . "includes/$envelat_file.php";
}

do_action( 'envelat_loaded' );

add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'envelat', false, dirname( plugin_basename( ENVELAT_FILE ) ) . '/languages' );
	},
	1
);
