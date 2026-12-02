<?php
defined( 'ABSPATH' ) || exit;

/** Hooks into uploads: converts the file, keeps the original, records both. */
class LiteWebP_Handler {

	/** @var array normalized converted path => original info */
	private static $pending = array();

	/** @var array|null conversion currently running (for crash diagnostics) */
	private static $current = null;

	const MIME_TO_FORMAT = array(
		'image/jpeg' => 'jpeg', 'image/jpg' => 'jpeg', 'image/png' => 'png', 'image/gif' => 'gif',
		'image/webp' => 'webp', 'image/bmp' => 'bmp', 'image/x-ms-bmp' => 'bmp', 'image/tiff' => 'tiff',
		'image/heic' => 'heic', 'image/heif' => 'heic', 'image/avif' => 'avif',
	);

	public static function init() {
		add_filter( 'wp_handle_upload', array( __CLASS__, 'on_upload' ), 20, 2 );
		add_filter( 'wp_handle_sideload', array( __CLASS__, 'on_upload' ), 20, 2 );
		add_action( 'add_attachment', array( __CLASS__, 'on_attachment' ) );
		add_filter( 'attachment_fields_to_edit', array( __CLASS__, 'attachment_field' ), 10, 2 );
		register_shutdown_function( array( __CLASS__, 'on_shutdown' ) );
	}

	/** If PHP dies mid-conversion (timeout / out of memory) record WHY so it shows in the log. */
	public static function on_shutdown() {
		if ( ! self::$current ) {
			return;
		}
		$e = error_get_last();
		$c = self::$current;
		self::$current = null;
		if ( ! empty( $c['dest'] ) && file_exists( $c['dest'] ) ) {
			wp_delete_file( $c['dest'] ); // remove half-written file
		}
		$why = $e && in_array( $e['type'], array( E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR ), true ) ? $e['message'] : 'request ended before conversion finished';
		self::log( $c['name'], $c['from'], $c['to'], $c['in'], 0, 0, 0, 'CRASHED: ' . $why . ' → lower max dimensions / raise PHP memory_limit or max_execution_time' );
	}

	/** Settings for this upload: saved settings, optionally overridden by the "this upload" panel. */
	public static function effective_settings() {
		$s = LiteWebP_Settings::get();
		$override_ok = ! empty( $_REQUEST['litewebp_override'] )
			&& isset( $_REQUEST['litewebp_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['litewebp_nonce'] ) ), 'litewebp_upload' )
			&& current_user_can( 'upload_files' );
		if ( $override_ok ) {
			$f = isset( $_REQUEST['litewebp_format'] ) ? sanitize_key( wp_unslash( $_REQUEST['litewebp_format'] ) ) : '';
			if ( 'keep' === $f ) {
				$s['enabled'] = 0;
			} elseif ( isset( LiteWebP_Capabilities::FORMATS[ $f ] ) ) {
				$s['enabled'] = 1;
				$s['format']  = $f;
			}
			if ( isset( $_REQUEST['litewebp_width'] ) ) {
				$s['max_width'] = max( 0, min( 20000, absint( wp_unslash( $_REQUEST['litewebp_width'] ) ) ) );
			}
			if ( isset( $_REQUEST['litewebp_height'] ) ) {
				$s['max_height'] = max( 0, min( 20000, absint( wp_unslash( $_REQUEST['litewebp_height'] ) ) ) );
			}
			if ( ! empty( $_REQUEST['litewebp_quality'] ) ) {
				$s['quality'] = max( 1, min( 100, absint( wp_unslash( $_REQUEST['litewebp_quality'] ) ) ) );
			}
			$fit = isset( $_REQUEST['litewebp_fit'] ) ? sanitize_key( wp_unslash( $_REQUEST['litewebp_fit'] ) ) : '';
			if ( in_array( $fit, array( 'inside', 'cover' ), true ) ) {
				$s['fit'] = $fit;
			}
		}
		return apply_filters( 'litewebp_settings', $s );
	}

	private static function is_animated( $file, $format ) {
		if ( ! in_array( $format, array( 'gif', 'webp' ), true ) ) {
			return false;
		}
		$head = file_get_contents( $file, false, null, 0, 1024 * 1024 );
		if ( 'webp' === $format ) {
			return false !== strpos( $head, 'ANIM' );
		}
		return preg_match_all( '/\x00\x21\xF9\x04/', $head ) > 1;
	}

	public static function on_upload( $upload, $context = 'upload' ) {
		if ( ! is_array( $upload ) || ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
			return $upload;
		}
		$s = self::effective_settings();
		if ( empty( $s['enabled'] ) ) {
			return $upload;
		}
		$src = $upload['file'];
		$mime = isset( $upload['type'] ) ? strtolower( $upload['type'] ) : '';
		if ( ! isset( self::MIME_TO_FORMAT[ $mime ] ) ) {
			return $upload; // SVG, PDF, video … untouched
		}
		$from = self::MIME_TO_FORMAT[ $mime ];
		$to   = $s['format'];
		if ( ! in_array( $from, (array) $s['sources'], true ) ) {
			return $upload;
		}
		if ( ! LiteWebP_Capabilities::can_write( $to ) ) {
			self::log( basename( $src ), $from, $to, 0, 0, 0, 0, 'skipped: server cannot write ' . $to );
			return $upload;
		}
		$engine = LiteWebP_Engine_Factory::make( $to );
		if ( ! $engine->can_read( $from ) ) {
			self::log( basename( $src ), $from, $to, 0, 0, 0, 0, 'skipped: server cannot read ' . $from );
			return $upload;
		}
		if ( self::is_animated( $src, $from ) ) {
			self::log( basename( $src ), $from, $to, 0, 0, 0, 0, 'skipped: animated image kept as is' );
			return $upload;
		}

		$size = @getimagesize( $src );

		// Safety valve: absurdly large images are left alone rather than risking a crashed upload.
		if ( $size && ! empty( $s['max_mp'] ) && ( $size[0] * $size[1] ) / 1000000 > $s['max_mp'] ) {
			self::log( basename( $src ), $from, $to, (int) filesize( $src ), 0, $size[0], $size[1], sprintf( 'skipped: %d MP is above your %d MP safety limit', round( $size[0] * $size[1] / 1000000 ), $s['max_mp'] ) );
			return $upload;
		}

		// Same format and nothing to resize → leave the file alone (re-encoding would only lose quality).
		if ( $from === $to && ! $s['recompress_same'] ) {
			$need_resize = $size && LiteWebP_Engine_Factory::compute_dims( $size[0], $size[1], $s['max_width'], $s['max_height'], $s['fit'] );
			if ( ! $need_resize ) {
				return $upload;
			}
		}

		$dir  = dirname( $src );
		$name = wp_unique_filename( $dir, pathinfo( $src, PATHINFO_FILENAME ) . '.' . LiteWebP_Capabilities::FORMATS[ $to ]['ext'] );
		$dest = trailingslashit( $dir ) . $name;

		self::$current = array( 'name' => basename( $src ), 'from' => $from, 'to' => $to, 'in' => (int) filesize( $src ), 'dest' => $dest );
		$res = $engine->convert( $src, $dest, $to, array(
			'quality'        => $s['quality'],
			'lossless'       => $s['lossless'],
			'max_width'      => $s['max_width'],
			'max_height'     => $s['max_height'],
			'fit'            => $s['fit'],
			'strip_metadata' => $s['strip_metadata'],
			'keep_icc'       => $s['keep_icc'],
			'background'     => $s['background'],
		) );

		self::$current = null;
		if ( is_wp_error( $res ) || ! file_exists( $dest ) ) {
			wp_delete_file( $dest );
			self::log( basename( $src ), $from, $to, 0, 0, 0, 0, 'failed: ' . ( is_wp_error( $res ) ? $res->get_error_message() : 'no output' ) );
			return $upload; // never block an upload because conversion failed
		}

		$in_bytes  = (int) filesize( $src );
		$out_bytes = (int) filesize( $dest );
		if ( $s['only_if_smaller'] && ! $res['resized'] && $out_bytes >= $in_bytes ) {
			wp_delete_file( $dest );
			self::log( basename( $src ), $from, $to, $in_bytes, $out_bytes, $res['width'], $res['height'], 'kept original: converted copy was not smaller' );
			return $upload;
		}

		self::$pending[ wp_normalize_path( $dest ) ] = array(
			'file' => $src, 'url' => $upload['url'], 'mime' => $mime, 'from' => $from, 'to' => $to,
			'in' => $in_bytes, 'out' => $out_bytes, 'w' => $res['width'], 'h' => $res['height'],
		);
		self::log( basename( $src ), $from, $to, $in_bytes, $out_bytes, $res['width'], $res['height'], 'converted' );

		if ( empty( $s['keep_original'] ) ) {
			wp_delete_file( $src );
			self::$pending[ wp_normalize_path( $dest ) ]['file'] = '';
		}

		$upload['file'] = $dest;
		$upload['url']  = trailingslashit( dirname( $upload['url'] ) ) . $name;
		$upload['type'] = LiteWebP_Capabilities::FORMATS[ $to ]['mime'];
		return $upload;
	}

	/** Attachment now exists: remember where the original lives. */
	public static function on_attachment( $post_id ) {
		$file = get_attached_file( $post_id );
		$key  = $file ? wp_normalize_path( $file ) : '';
		if ( ! $key || ! isset( self::$pending[ $key ] ) ) {
			return;
		}
		$p = self::$pending[ $key ];
		unset( self::$pending[ $key ] );
		update_post_meta( $post_id, '_litewebp_converted', array( 'from' => $p['from'], 'to' => $p['to'], 'in' => $p['in'], 'out' => $p['out'] ) );
		if ( $p['file'] ) {
			update_post_meta( $post_id, '_litewebp_original_file', _wp_relative_upload_path( $p['file'] ) );
			update_post_meta( $post_id, '_litewebp_original_url', esc_url_raw( $p['url'] ) );
		}
	}

	/** Shows the kept original on the attachment screen. */
	public static function attachment_field( $fields, $post ) {
		$conv = get_post_meta( $post->ID, '_litewebp_converted', true );
		if ( ! $conv ) {
			return $fields;
		}
		$url  = get_post_meta( $post->ID, '_litewebp_original_url', true );
		$save = $conv['in'] ? max( 0, round( ( 1 - $conv['out'] / $conv['in'] ) * 100 ) ) : 0;
		$html = sprintf(
			/* translators: 1: from format 2: to format 3: original size 4: new size 5: percent */
			esc_html__( '%1$s → %2$s · %3$s → %4$s (−%5$d%%)', 'litewebp-image-converter' ),
			strtoupper( esc_html( $conv['from'] ) ), strtoupper( esc_html( $conv['to'] ) ),
			esc_html( size_format( $conv['in'] ) ), esc_html( size_format( $conv['out'] ) ), (int) $save
		);
		if ( $url ) {
			$html .= ' · <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open original', 'litewebp-image-converter' ) . '</a>';
		}
		$fields['litewebp_info'] = array( 'label' => LITEWEBP_NAME, 'input' => 'html', 'html' => $html );
		return $fields;
	}

	public static function log( $name, $from, $to, $in, $out, $w, $h, $status ) {
		$log = get_option( 'litewebp_log', array() );
		array_unshift( $log, array( 't' => time(), 'name' => $name, 'from' => $from, 'to' => $to, 'in' => $in, 'out' => $out, 'w' => $w, 'h' => $h, 'status' => $status ) );
		update_option( 'litewebp_log', array_slice( $log, 0, 30 ), false );
	}
}
