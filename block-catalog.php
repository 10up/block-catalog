<?php
/**
 * Plugin Name:       Block Catalog
 * Description:       Keep track of which Gutenberg Blocks are used across your site.
 * Version:           1.6.3
 * Requires at least: 6.8
 * Requires PHP:      7.4
 * Author:            10up
 * Author URI:        https://10up.com
 * License:           GPL-2.0-or-later
 * License URI:       https://spdx.org/licenses/GPL-2.0-or-later.html
 * Text Domain:       block-catalog
 * Domain Path:       /languages
 *
 * @package           BlockCatalog
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Useful global constants.
define( 'BLOCK_CATALOG_PLUGIN_VERSION', '1.6.3' );
define( 'BLOCK_CATALOG_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'BLOCK_CATALOG_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'BLOCK_CATALOG_PLUGIN_INC', BLOCK_CATALOG_PLUGIN_PATH . 'includes/' );
define( 'BLOCK_CATALOG_PLUGIN_FILE', plugin_basename( __FILE__ ) );
define( 'BLOCK_CATALOG_PLUGIN_BASENAME', plugin_basename( __DIR__ . '/block-catalog.php' ) );

define( 'BLOCK_CATALOG_TAXONOMY', 'block-catalog' );

// Require Composer autoloader if it exists.
if ( file_exists( BLOCK_CATALOG_PLUGIN_PATH . 'vendor/autoload.php' ) ) {
	require_once BLOCK_CATALOG_PLUGIN_PATH . 'vendor/autoload.php';
} else {
	require_once BLOCK_CATALOG_PLUGIN_PATH . 'autoload.php';
}

// Include files.
require_once __DIR__ . '/includes/utility.php';
require_once __DIR__ . '/includes/core.php';

// Activation/Deactivation.
register_activation_hook( __FILE__, '\BlockCatalog\activate' );
register_deactivation_hook( __FILE__, '\BlockCatalog\deactivate' );

// Bootstrap.
BlockCatalog\setup();
