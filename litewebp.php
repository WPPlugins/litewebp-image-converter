<?php
/**
 * Plugin Name:       LiteWebP Image Converter
 * Description:       Convert, resize and optimize images on upload to WebP, AVIF, JPG or PNG. Keeps your original file. Works with the Media Library, Gutenberg and Elementor.
 * Version:           1.2.4
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Vishal Sirka
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       litewebp-image-converter
 */

defined( 'ABSPATH' ) || exit;

/*
 * Display name and author used inside the admin screens. To rename the plugin, also change
 * "Plugin Name" in the header above.
 */
define( 'LITEWEBP_NAME', 'LiteWebP Image Converter' );
define( 'LITEWEBP_AUTHOR', 'Vishal Sirka' );

define( 'LITEWEBP_VERSION', '1.2.4' );
define( 'LITEWEBP_FILE', __FILE__ );
define( 'LITEWEBP_DIR', plugin_dir_path( __FILE__ ) );
define( 'LITEWEBP_URL', plugin_dir_url( __FILE__ ) );

require_once LITEWEBP_DIR . 'includes/class-capabilities.php';
require_once LITEWEBP_DIR . 'includes/class-engine.php';
require_once LITEWEBP_DIR . 'includes/class-settings.php';
require_once LITEWEBP_DIR . 'includes/class-handler.php';
require_once LITEWEBP_DIR . 'includes/class-bulk.php';
require_once LITEWEBP_DIR . 'includes/class-admin.php';

add_action( 'plugins_loaded', function () {
	LiteWebP_Settings::maybe_migrate_legacy();
	LiteWebP_Handler::init();
	LiteWebP_Bulk::init();
	LiteWebP_Frontend::init();
	if ( is_admin() ) {
		LiteWebP_Admin::init();
	}
} );

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'upload.php?page=litewebp' ) ) . '">' . esc_html__( 'Settings', 'litewebp-image-converter' ) . '</a>' );
	return $links;
} );
