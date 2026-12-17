<?php
/**
 * Plugin Name:       Stilling Waves Bible Verse Previews
 * Plugin URI:        https://stillingwaves.com/bible-verse-previews/
 * Description:       Bible verse tooltips served from your own site: references such as John 3:16, Ps 23 or 1 Cor. 13:4-7 link to the free Stilling Waves Bible, with a preview of the verses. Plus today's Daily Office lectionary readings. No external scripts, no tracking, no cookies.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Stilling Waves Press
 * Author URI:        https://stillingwaves.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       stilling-waves-bible-verse-previews
 *
 * @package BibleVersePreviews
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SWBVP_VERSION', '1.0.0' );
define( 'SWBVP_FILE', __FILE__ );
define( 'SWBVP_DIR', plugin_dir_path( __FILE__ ) );
define( 'SWBVP_URL', plugin_dir_url( __FILE__ ) );

require_once SWBVP_DIR . 'includes/class-swbvp-bible.php';
require_once SWBVP_DIR . 'includes/class-swbvp-links.php';
require_once SWBVP_DIR . 'includes/class-swbvp-parser.php';
require_once SWBVP_DIR . 'includes/class-swbvp-tagger.php';
require_once SWBVP_DIR . 'includes/class-swbvp-settings.php';
require_once SWBVP_DIR . 'includes/class-swbvp-plugin.php';
require_once SWBVP_DIR . 'includes/class-swbvp-lectionary.php';
require_once SWBVP_DIR . 'includes/class-swbvp-readings.php';

register_activation_hook( __FILE__, array( 'SWBVP_Plugin', 'activate' ) );
SWBVP_Plugin::instance()->hooks();
SWBVP_Readings::hooks();
