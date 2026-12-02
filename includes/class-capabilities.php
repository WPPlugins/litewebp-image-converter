<?php
defined( 'ABSPATH' ) || exit;

/** Detects what the server can do (Imagick / GD, WebP, AVIF …). */
class LiteWebP_Capabilities {

	const FORMATS = array(
		'jpeg' => array( 'label' => 'JPG',  'mime' => 'image/jpeg', 'ext' => 'jpg' ),
		'png'  => array( 'label' => 'PNG',  'mime' => 'image/png',  'ext' => 'png' ),
		'webp' => array( 'label' => 'WebP', 'mime' => 'image/webp', 'ext' => 'webp' ),
		'avif' => array( 'label' => 'AVIF', 'mime' => 'image/avif', 'ext' => 'avif' ),
	);

	public static function has_imagick() {
		return extension_loaded( 'imagick' ) && class_exists( 'Imagick' );
	}

	public static function has_gd() {
		return extension_loaded( 'gd' ) && function_exists( 'imagecreatetruecolor' );
	}

	public static function imagick_format( $fmt ) {
		if ( ! self::has_imagick() ) {
			return false;
		}
		try {
			return (bool) Imagick::queryFormats( strtoupper( $fmt ) );
		} catch ( Throwable $e ) {
			return false;
		}
	}

	/**
	 * queryFormats() also lists READ-ONLY formats (common for AVIF), so we really encode
	 * a tiny image once and cache the verdict.
	 */
	public static function imagick_can_write( $fmt ) {
		static $memo = array();
		$fmt = strtoupper( $fmt );
		if ( isset( $memo[ $fmt ] ) ) {
			return $memo[ $fmt ];
		}
		if ( ! self::imagick_format( $fmt ) ) {
			return $memo[ $fmt ] = false;
		}
		$v   = Imagick::getVersion();
		$key = 'litewebp_w_' . md5( $fmt . ( $v['versionString'] ?? '' ) );
		$hit = get_transient( $key );
		if ( false !== $hit ) {
			return $memo[ $fmt ] = ( '1' === $hit );
		}
		$ok = false;
		try {
			$im = new Imagick();
			$im->newImage( 16, 16, new ImagickPixel( '#3a7bd5' ) );
			$im->setImageFormat( strtolower( $fmt ) );
			$ok = strlen( $im->getImageBlob() ) > 0;
			$im->clear();
		} catch ( Throwable $e ) {
			$ok = false;
		}
		set_transient( $key, $ok ? '1' : '0', WEEK_IN_SECONDS );
		return $memo[ $fmt ] = $ok;
	}

	/** Can the best available engine WRITE this format? */
	public static function can_write( $fmt ) {
		if ( in_array( $fmt, array( 'jpeg', 'png' ), true ) ) {
			return self::has_imagick() || self::has_gd();
		}
		if ( 'webp' === $fmt ) {
			return self::imagick_can_write( 'WEBP' ) || ( self::has_gd() && function_exists( 'imagewebp' ) );
		}
		if ( 'avif' === $fmt ) {
			return self::imagick_can_write( 'AVIF' ) || ( self::has_gd() && function_exists( 'imageavif' ) );
		}
		return false;
	}

	public static function writable_formats() {
		$out = array();
		foreach ( self::FORMATS as $k => $v ) {
			if ( self::can_write( $k ) ) {
				$out[ $k ] = $v;
			}
		}
		return $out;
	}

	public static function report() {
		$imv = '';
		if ( self::has_imagick() ) {
			$v   = Imagick::getVersion();
			$imv = isset( $v['versionString'] ) ? $v['versionString'] : '';
		}
		return array(
			'engine'       => self::has_imagick() ? 'Imagick (ImageMagick)' : ( self::has_gd() ? 'GD' : 'none' ),
			'imagick'      => self::has_imagick() ? $imv : '',
			'gd'           => self::has_gd(),
			'formats'      => array_map( array( __CLASS__, 'can_write' ), array_combine( array_keys( self::FORMATS ), array_keys( self::FORMATS ) ) ),
			'heic_read'    => self::imagick_format( 'HEIC' ),
			'tiff_read'    => self::imagick_format( 'TIFF' ),
			'memory_limit' => ini_get( 'memory_limit' ),
			'max_exec'     => ini_get( 'max_execution_time' ),
			'upload_max'   => ini_get( 'upload_max_filesize' ),
			'php'          => PHP_VERSION,
		);
	}
}
