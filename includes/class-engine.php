<?php
defined( 'ABSPATH' ) || exit;

/**
 * Engines do the actual pixel work. The handler only talks to this interface,
 * so a remote engine (e.g. the Image Studio web app) can be plugged in later
 * through the `litewebp_engine` filter without touching anything else.
 */
interface LiteWebP_Engine {
	public function name();
	/** Can this engine decode the given source format key (jpeg, png, gif, webp, bmp, tiff, heic, avif)? */
	public function can_read( $format );
	/**
	 * @param string $src    Source file path.
	 * @param string $dest   Destination file path (will be written).
	 * @param string $format Target: jpeg|png|webp|avif.
	 * @param array  $o      quality, lossless, max_width, max_height, fit, strip_metadata, keep_icc, background
	 * @return array|WP_Error  [ width, height, orig_width, orig_height, resized ]
	 */
	public function convert( $src, $dest, $format, array $o );
}

class LiteWebP_Engine_Factory {
	/** Best engine for the target format (Imagick preferred; GD if Imagick cannot write that format). */
	public static function make( $target = null ) {
		$imagick_ok = LiteWebP_Capabilities::has_imagick();
		if ( $imagick_ok && $target && in_array( $target, array( 'webp', 'avif' ), true ) && ! LiteWebP_Capabilities::imagick_can_write( strtoupper( $target ) ) ) {
			$imagick_ok = false;
		}
		if ( $imagick_ok ) {
			$engine = new LiteWebP_Engine_Imagick();
		} else {
			$engine = new LiteWebP_Engine_GD();
		}
		/** Allows swapping in another engine (e.g. a remote server). */
		return apply_filters( 'litewebp_engine', $engine );
	}

	/** Pure maths so both engines behave identically. Never enlarges. Returns null if no resize needed. */
	public static function compute_dims( $ow, $oh, $mw, $mh, $fit ) {
		$mw = max( 0, (int) $mw );
		$mh = max( 0, (int) $mh );
		if ( ! $mw && ! $mh ) {
			return null;
		}
		if ( 'cover' === $fit && $mw && $mh ) {
			$k  = min( 1, $ow / $mw, $oh / $mh );     // shrink the box if the source is smaller
			$bw = max( 1, (int) round( $mw * $k ) );
			$bh = max( 1, (int) round( $mh * $k ) );
			if ( $bw === $ow && $bh === $oh ) {
				return null;
			}
			$s = max( $bw / $ow, $bh / $oh );
			return array(
				'resize' => array( max( $bw, (int) ceil( $ow * $s ) ), max( $bh, (int) ceil( $oh * $s ) ) ),
				'crop'   => array( $bw, $bh ),
			);
		}
		$s = 1.0;
		if ( $mw ) {
			$s = min( $s, $mw / $ow );
		}
		if ( $mh ) {
			$s = min( $s, $mh / $oh );
		}
		if ( $s >= 1 ) {
			return null;
		}
		return array( 'resize' => array( max( 1, (int) round( $ow * $s ) ), max( 1, (int) round( $oh * $s ) ) ), 'crop' => null );
	}
}

/* ───────────────────────────── Imagick (best quality) ───────────────────────────── */
class LiteWebP_Engine_Imagick implements LiteWebP_Engine {

	public function name() {
		return 'Imagick';
	}

	public function can_read( $format ) {
		$map = array( 'jpeg' => 'JPEG', 'png' => 'PNG', 'gif' => 'GIF', 'webp' => 'WEBP', 'bmp' => 'BMP', 'tiff' => 'TIFF', 'heic' => 'HEIC', 'avif' => 'AVIF' );
		return isset( $map[ $format ] ) && LiteWebP_Capabilities::imagick_format( $map[ $format ] );
	}

	public function convert( $src, $dest, $format, array $o ) {
		try {
			wp_raise_memory_limit( 'image' );
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 300 ); // phpcs:ignore
			}
			$im = new Imagick();

			// Huge JPEG + small target: let the decoder shrink while reading (much faster, far less memory).
			$info = @getimagesize( $src );
			$ow0  = $info ? (int) $info[0] : 0;
			$oh0  = $info ? (int) $info[1] : 0;
			if ( $info && IMAGETYPE_JPEG === $info[2] ) {
				$pre = LiteWebP_Engine_Factory::compute_dims( $ow0, $oh0, $o['max_width'], $o['max_height'], $o['fit'] );
				if ( $pre ) {
					$hint = 2 * max( $pre['resize'][0], $pre['resize'][1] ); // keeps >= 2x the target: no visible loss
					if ( $hint < min( $ow0, $oh0 ) ) {
						$im->setOption( 'jpeg:size', $hint . 'x' . $hint );
					}
				}
			}
			$im->readImage( $src . '[0]' ); // first frame only
			$this->orient( $im );

			$ow = $im->getImageWidth();
			$oh = $im->getImageHeight();

			// Colour: CMYK/other → sRGB so every browser shows the right colours. Keep ICC for RGB sources.
			$icc  = '';
			$cs   = $im->getImageColorspace();
			$cmyk = ( Imagick::COLORSPACE_CMYK === $cs );
			if ( ! $cmyk && ! empty( $o['keep_icc'] ) ) {
				try {
					$icc = $im->getImageProfile( 'icc' );
				} catch ( Throwable $e ) {
					$icc = '';
				}
			}
			if ( $cmyk || ( Imagick::COLORSPACE_SRGB !== $cs && Imagick::COLORSPACE_GRAY !== $cs && Imagick::COLORSPACE_RGB !== $cs ) ) {
				$im->transformImageColorspace( Imagick::COLORSPACE_SRGB );
			}

			// Resize (Lanczos) / crop
			$dims    = LiteWebP_Engine_Factory::compute_dims( $ow, $oh, $o['max_width'], $o['max_height'], $o['fit'] );
			$resized = false;
			if ( $dims ) {
				$im->resizeImage( $dims['resize'][0], $dims['resize'][1], Imagick::FILTER_LANCZOS, 1 );
				if ( $dims['crop'] ) {
					$x = (int) floor( ( $dims['resize'][0] - $dims['crop'][0] ) / 2 );
					$y = (int) floor( ( $dims['resize'][1] - $dims['crop'][1] ) / 2 );
					$im->cropImage( $dims['crop'][0], $dims['crop'][1], $x, $y );
					$im->setImagePage( 0, 0, 0, 0 );
				}
				$resized = true;
			}

			// Transparency → solid background for JPEG
			if ( 'jpeg' === $format && $im->getImageAlphaChannel() ) {
				$bg = new Imagick();
				$bg->newImage( $im->getImageWidth(), $im->getImageHeight(), new ImagickPixel( $o['background'] ) );
				$bg->compositeImage( $im, Imagick::COMPOSITE_OVER, 0, 0 );
				$im->clear();
				$im = $bg;
			}

			$q = max( 1, min( 100, (int) $o['quality'] ) );
			if ( ! empty( $o['strip_metadata'] ) ) {
				$im->stripImage();
			}
			if ( $icc ) {
				try {
					$im->profileImage( 'icc', $icc );
				} catch ( Throwable $e ) { // phpcs:ignore
				}
			}

			switch ( $format ) {
				case 'jpeg':
					$im->setImageFormat( 'jpeg' );
					$im->setImageCompressionQuality( $q );
					if ( $q >= 85 ) {
						$im->setSamplingFactors( array( '1x1', '1x1', '1x1' ) ); // 4:4:4 – no colour bleed
					}
					$im->setInterlaceScheme( Imagick::INTERLACE_PLANE ); // progressive
					break;
				case 'png':
					$im->setImageFormat( 'png' );
					$im->setOption( 'png:compression-level', '9' );
					$im->setImageCompressionQuality( 95 );
					break;
				case 'webp':
					$im->setImageFormat( 'webp' );
					$im->setImageCompressionQuality( $q );
					$im->setOption( 'webp:method', ( $im->getImageWidth() * $im->getImageHeight() > 4000000 ) ? '4' : '6' ); // 6 = tiny gain, much slower on big images
					$im->setOption( 'webp:alpha-quality', '100' );
					if ( ! empty( $o['lossless'] ) ) {
						$im->setOption( 'webp:lossless', 'true' );
					}
					break;
				case 'avif':
					$im->setImageFormat( 'avif' );
					$im->setImageCompressionQuality( $q );
					break;
				default:
					return new WP_Error( 'litewebp_format', 'Unsupported target format' );
			}

			$blob = $im->getImageBlob();
			$w    = $im->getImageWidth();
			$h    = $im->getImageHeight();
			$im->clear();
			if ( '' === $blob ) {
				return new WP_Error( 'litewebp_empty', 'Imagick produced an empty ' . $format . ' file (encoder missing on this server)' );
			}
			if ( false === file_put_contents( $dest, $blob ) ) {
				return new WP_Error( 'litewebp_write', 'Could not write converted file' );
			}
			return array( 'width' => $w, 'height' => $h, 'orig_width' => $ow0 ? $ow0 : $ow, 'orig_height' => $oh0 ? $oh0 : $oh, 'resized' => $resized );
		} catch ( Throwable $e ) {
			return new WP_Error( 'litewebp_imagick', $e->getMessage() );
		}
	}

	private function orient( Imagick $im ) {
		if ( method_exists( $im, 'autoOrient' ) ) {
			$im->autoOrient();
			return;
		}
		$o   = $im->getImageOrientation();
		$none = new ImagickPixel( 'none' );
		switch ( $o ) {
			case Imagick::ORIENTATION_BOTTOMRIGHT:
				$im->rotateImage( $none, 180 );
				break;
			case Imagick::ORIENTATION_RIGHTTOP:
				$im->rotateImage( $none, 90 );
				break;
			case Imagick::ORIENTATION_LEFTBOTTOM:
				$im->rotateImage( $none, -90 );
				break;
			case Imagick::ORIENTATION_TOPRIGHT:
				$im->flopImage();
				break;
			case Imagick::ORIENTATION_BOTTOMLEFT:
				$im->flipImage();
				break;
		}
		$im->setImageOrientation( Imagick::ORIENTATION_TOPLEFT );
	}
}

/* ───────────────────────────── GD (fallback) ───────────────────────────── */
class LiteWebP_Engine_GD implements LiteWebP_Engine {

	public function name() {
		return 'GD';
	}

	public function can_read( $format ) {
		$map = array(
			'jpeg' => 'imagecreatefromjpeg', 'png' => 'imagecreatefrompng', 'gif' => 'imagecreatefromgif',
			'webp' => 'imagecreatefromwebp', 'bmp' => 'imagecreatefrombmp', 'avif' => 'imagecreatefromavif',
		);
		return isset( $map[ $format ] ) && function_exists( $map[ $format ] );
	}

	public function convert( $src, $dest, $format, array $o ) {
		try {
			wp_raise_memory_limit( 'image' );
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 300 ); // phpcs:ignore
			}
			$data = file_get_contents( $src );
			$img  = $data ? @imagecreatefromstring( $data ) : false;
			unset( $data );
			if ( ! $img ) {
				return new WP_Error( 'litewebp_gd_read', 'GD could not read this image' );
			}
			if ( function_exists( 'imagepalettetotruecolor' ) ) {
				imagepalettetotruecolor( $img );
			}
			// EXIF orientation (JPEG)
			if ( function_exists( 'exif_read_data' ) && false !== stripos( (string) mime_content_type( $src ), 'jpeg' ) ) {
				$exif = @exif_read_data( $src );
				$ori  = isset( $exif['Orientation'] ) ? (int) $exif['Orientation'] : 1;
				$deg  = array( 3 => 180, 6 => -90, 8 => 90 );
				if ( isset( $deg[ $ori ] ) ) {
					$rot = imagerotate( $img, $deg[ $ori ], 0 );
					if ( $rot ) {
						$img = $rot;
					}
				}
			}
			$ow = imagesx( $img );
			$oh = imagesy( $img );

			$dims    = LiteWebP_Engine_Factory::compute_dims( $ow, $oh, $o['max_width'], $o['max_height'], $o['fit'] );
			$resized = false;
			if ( $dims ) {
				$out = imagecreatetruecolor( $dims['resize'][0], $dims['resize'][1] );
				imagealphablending( $out, false );
				imagesavealpha( $out, true );
				imagefill( $out, 0, 0, imagecolorallocatealpha( $out, 0, 0, 0, 127 ) );
				imagecopyresampled( $out, $img, 0, 0, 0, 0, $dims['resize'][0], $dims['resize'][1], $ow, $oh );
				if ( $dims['crop'] ) {
					$x    = (int) floor( ( $dims['resize'][0] - $dims['crop'][0] ) / 2 );
					$y    = (int) floor( ( $dims['resize'][1] - $dims['crop'][1] ) / 2 );
					$crop = imagecrop( $out, array( 'x' => $x, 'y' => $y, 'width' => $dims['crop'][0], 'height' => $dims['crop'][1] ) );
					if ( $crop ) {
						$out = $crop;
					}
				}
				$img     = $out;
				$resized = true;
			}

			$w = imagesx( $img );
			$h = imagesy( $img );
			$q = max( 1, min( 100, (int) $o['quality'] ) );

			if ( 'jpeg' === $format ) { // flatten transparency on the chosen background
				$rgb = sscanf( ltrim( $o['background'], '#' ), '%02x%02x%02x' );
				$bg  = imagecreatetruecolor( $w, $h );
				imagefill( $bg, 0, 0, imagecolorallocate( $bg, $rgb[0], $rgb[1], $rgb[2] ) );
				imagealphablending( $bg, true );
				imagecopy( $bg, $img, 0, 0, 0, 0, $w, $h );
				$img = $bg;
				imageinterlace( $img, true );
			} else {
				imagealphablending( $img, false );
				imagesavealpha( $img, true );
			}

			$ok = false;
			ob_start();
			try {
				switch ( $format ) {
					case 'jpeg':
						$ok = imagejpeg( $img, null, $q );
						break;
					case 'png':
						$ok = imagepng( $img, null, 9 );
						break;
					case 'webp':
						$ok = imagewebp( $img, null, ! empty( $o['lossless'] ) && defined( 'IMG_WEBP_LOSSLESS' ) ? IMG_WEBP_LOSSLESS : $q );
						break;
					case 'avif':
						$ok = function_exists( 'imageavif' ) ? imageavif( $img, null, $q ) : false;
						break;
					default:
						$ok = false;
				}
			} finally {
				$blob = ob_get_clean(); // always closed, even if encoding throws
			}
			if ( ! $ok || '' === $blob ) {
				return new WP_Error( 'litewebp_gd_write', 'GD could not encode ' . $format );
			}
			file_put_contents( $dest, $blob );
			return array( 'width' => $w, 'height' => $h, 'orig_width' => $ow, 'orig_height' => $oh, 'resized' => $resized );
		} catch ( Throwable $e ) {
			return new WP_Error( 'litewebp_gd', $e->getMessage() );
		}
	}
}
