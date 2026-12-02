<?php
/**
 * Removes plugin settings when the plugin is deleted.
 * Converted image files and per-attachment meta are intentionally kept so existing links keep working.
 *
 * @package LiteWebP
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'litewebp_settings' );
delete_option( 'litewebp_log' );
delete_option( 'litewebp_migrated' );
