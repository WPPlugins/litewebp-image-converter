<?php
defined( 'ABSPATH' ) || exit;

class LiteWebP_Settings {

	const OPTION = 'litewebp_settings';

	/** Source types that can be converted (keys are internal format names). */
	const SOURCES = array(
		'jpeg' => 'JPG / JPEG',
		'png'  => 'PNG',
		'gif'  => 'GIF (static only)',
		'webp' => 'WebP (static only)',
		'bmp'  => 'BMP',
		'tiff' => 'TIFF',
		'heic' => 'HEIC / HEIF (needs Imagick with HEIC)',
		'avif' => 'AVIF',
	);

	/** One-time import of data saved by early test builds of this plugin (previously prefixed "pxm"). */
	public static function maybe_migrate_legacy() {
		if ( get_option( 'litewebp_migrated' ) ) {
			return;
		}
		update_option( 'litewebp_migrated', 1 );
		$old = get_option( 'pxm_settings' );
		if ( $old && false === get_option( self::OPTION ) ) {
			update_option( self::OPTION, self::sanitize( $old ) );
		}
		if ( $old ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off key rename, runs once.
			$wpdb->query( "UPDATE {$wpdb->postmeta} SET meta_key = REPLACE(meta_key, '_pxm_', '_litewebp_') WHERE meta_key LIKE '\\_pxm\\_%'" );
			delete_option( 'pxm_settings' );
			delete_option( 'pxm_log' );
		}
	}

	public static function defaults() {
		return array(
			'enabled'         => 1,
			'format'          => 'webp',
			'quality'         => 82,
			'lossless'        => 0,
			'max_width'       => 2560, // same as WordPress's own big-image limit: faster, and avoids a second "-scaled" copy
			'max_height'      => 2560,
			'max_mp'          => 80,   // skip (keep original) above this many megapixels; 0 = no limit
			'fit'             => 'inside',
			'sources'         => array( 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'heic' ),
			'keep_original'   => 1,
			'only_if_smaller' => 1,
			'recompress_same' => 0,
			'serve_siblings'  => 1,
			'strip_metadata'  => 1,
			'keep_icc'        => 1,
			'background'      => '#ffffff',
		);
	}

	public static function get() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function sanitize( $in ) {
		$d   = self::defaults();
		$in  = is_array( $in ) ? $in : array();
		$out = array();
		$out['enabled']         = empty( $in['enabled'] ) ? 0 : 1;
		$out['format']          = isset( LiteWebP_Capabilities::FORMATS[ $in['format'] ?? '' ] ) ? $in['format'] : $d['format'];
		$out['quality']         = max( 1, min( 100, (int) ( $in['quality'] ?? $d['quality'] ) ) );
		$out['lossless']        = empty( $in['lossless'] ) ? 0 : 1;
		$out['max_width']       = max( 0, min( 20000, (int) ( $in['max_width'] ?? 0 ) ) );
		$out['max_height']      = max( 0, min( 20000, (int) ( $in['max_height'] ?? 0 ) ) );
		$out['max_mp']          = max( 0, min( 1000, (int) ( $in['max_mp'] ?? $d['max_mp'] ) ) );
		$out['fit']             = in_array( $in['fit'] ?? '', array( 'inside', 'cover' ), true ) ? $in['fit'] : 'inside';
		$out['sources']         = array_values( array_intersect( array_keys( self::SOURCES ), (array) ( $in['sources'] ?? array() ) ) );
		foreach ( array( 'keep_original', 'only_if_smaller', 'recompress_same', 'strip_metadata', 'keep_icc', 'serve_siblings' ) as $k ) {
			$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
		}
		$bg                     = sanitize_hex_color( $in['background'] ?? '' );
		$out['background']      = $bg ? $bg : '#ffffff';
		return $out;
	}
}
