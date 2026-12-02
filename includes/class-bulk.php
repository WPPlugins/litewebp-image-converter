<?php
defined( 'ABSPATH' ) || exit;

/**
 * Existing media: creates converted copies NEXT TO the originals (photo.jpg → photo.jpg.webp).
 * Nothing in the database / pages is rewritten, so it is fully reversible.
 * The front end (LiteWebP_Frontend) swaps URLs to the copy when it exists.
 */
class LiteWebP_Bulk {

	const MIMES = array( 'image/jpeg', 'image/png' );

	public static function init() {
		add_action( 'wp_ajax_litewebp_bulk_ids', array( __CLASS__, 'ajax_ids' ) );
		add_action( 'wp_ajax_litewebp_bulk_run', array( __CLASS__, 'ajax_run' ) );
		add_action( 'wp_ajax_litewebp_bulk_clean', array( __CLASS__, 'ajax_clean' ) );
		add_action( 'delete_attachment', array( __CLASS__, 'on_delete' ) );
	}

	/** Attachments that are still plain jpg/png and not handled yet. */
	public static function eligible_ids() {
		return get_posts( array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => self::MIMES,
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'no_found_rows'  => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin-only, one-off batch listing.
			'meta_query'     => array(
				'relation' => 'AND',
				array( 'key' => '_litewebp_converted', 'compare' => 'NOT EXISTS' ),
				array( 'key' => '_litewebp_bulk', 'compare' => 'NOT EXISTS' ),
			),
		) );
	}

	public static function ajax_ids() {
		check_ajax_referer( 'litewebp_bulk', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Forbidden', 403 );
		}
		wp_send_json_success( array( 'ids' => self::eligible_ids() ) );
	}

	public static function ajax_run() {
		check_ajax_referer( 'litewebp_bulk', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Forbidden', 403 );
		}
		$ids = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
		$out = array();
		foreach ( array_slice( $ids, 0, 5 ) as $id ) {
			$out[ $id ] = self::process( $id );
		}
		wp_send_json_success( $out );
	}

	public static function process( $id ) {
		$s    = LiteWebP_Settings::get();
		$to   = $s['format'];
		if ( ! in_array( $to, array( 'webp', 'avif' ), true ) || ! LiteWebP_Capabilities::can_write( $to ) ) {
			return array( 'status' => 'error', 'msg' => 'Choose WebP or AVIF as output format (and make sure the server supports it).' );
		}
		$file = get_attached_file( $id );
		if ( ! $file || ! file_exists( $file ) ) {
			update_post_meta( $id, '_litewebp_bulk', array( 'files' => array(), 'in' => 0, 'out' => 0, 'note' => 'file missing' ) );
			return array( 'status' => 'skipped', 'msg' => 'file missing' );
		}
		$engine = LiteWebP_Engine_Factory::make( $to );
		$ext    = LiteWebP_Capabilities::FORMATS[ $to ]['ext'];
		$dir    = dirname( $file );
		$paths  = array( $file );
		$meta   = wp_get_attachment_metadata( $id );
		if ( ! empty( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $sz ) {
				if ( ! empty( $sz['file'] ) ) {
					$paths[] = $dir . '/' . $sz['file'];
				}
			}
		}
		$made = array(); $in = 0; $out = 0; $err = '';
		foreach ( array_unique( $paths ) as $src ) {
			if ( ! file_exists( $src ) ) {
				continue;
			}
			$dest = $src . '.' . $ext;
			if ( file_exists( $dest ) ) {
				$made[] = _wp_relative_upload_path( $dest );
				continue;
			}
			// Same dimensions as the original so layouts never change.
			$r = $engine->convert( $src, $dest, $to, array(
				'quality' => $s['quality'], 'lossless' => $s['lossless'], 'max_width' => 0, 'max_height' => 0, 'fit' => 'inside',
				'strip_metadata' => $s['strip_metadata'], 'keep_icc' => $s['keep_icc'], 'background' => $s['background'],
			) );
			if ( is_wp_error( $r ) || ! file_exists( $dest ) ) {
				wp_delete_file( $dest );
				$err = is_wp_error( $r ) ? $r->get_error_message() : 'no output';
				continue;
			}
			$a = (int) filesize( $src );
			$b = (int) filesize( $dest );
			if ( $b >= $a ) { // not smaller → keep serving the original
				wp_delete_file( $dest );
				continue;
			}
			$in += $a; $out += $b;
			$made[] = _wp_relative_upload_path( $dest );
		}
		update_post_meta( $id, '_litewebp_bulk', array( 'files' => $made, 'in' => $in, 'out' => $out, 'fmt' => $to ) );
		LiteWebP_Handler::log( basename( $file ), 'existing', $to, $in, $out, 0, 0, $made ? sprintf( 'bulk: %d file(s) created', count( $made ) ) : ( $err ? 'bulk failed: ' . $err : 'bulk: nothing smaller' ) );
		return array( 'status' => $made ? 'done' : 'skipped', 'in' => $in, 'out' => $out, 'msg' => $err );
	}

	/** Undo: delete every converted copy this tool created. */
	public static function ajax_clean() {
		check_ajax_referer( 'litewebp_bulk', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Forbidden', 403 );
		}
		$ids = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => '_litewebp_bulk' // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin-only undo.
		, 'no_found_rows' => true ) );
		$n = 0;
		foreach ( $ids as $id ) {
			$n += self::remove_files( $id );
			delete_post_meta( $id, '_litewebp_bulk' );
		}
		wp_send_json_success( array( 'deleted' => $n, 'attachments' => count( $ids ) ) );
	}

	private static function remove_files( $id ) {
		$m = get_post_meta( $id, '_litewebp_bulk', true );
		$n = 0;
		if ( ! empty( $m['files'] ) ) {
			$base = wp_get_upload_dir()['basedir'];
			foreach ( $m['files'] as $rel ) {
				$p = wp_normalize_path( $base . '/' . $rel );
				if ( 0 === strpos( $p, wp_normalize_path( $base ) ) && file_exists( $p ) ) {
					wp_delete_file( $p );
					$n++;
				}
			}
		}
		return $n;
	}

	public static function on_delete( $id ) {
		self::remove_files( $id );
	}

	public static function stats() {
		global $wpdb;
		$rows = $wpdb->get_col( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_litewebp_bulk'" ); // phpcs:ignore
		$a = 0; $b = 0; $n = 0;
		foreach ( $rows as $r ) {
			$m = maybe_unserialize( $r );
			if ( ! empty( $m['files'] ) ) {
				$n++;
				$a += (int) $m['in'];
				$b += (int) $m['out'];
			}
		}
		return array( 'attachments' => $n, 'in' => $a, 'out' => $b );
	}
}

/** Front end: swap upload URLs (jpg/png) to the converted copy when it exists. */
class LiteWebP_Frontend {

	private static $cache = array();

	public static function init() {
		if ( is_admin() ) {
			return;
		}
		$s = LiteWebP_Settings::get();
		if ( empty( $s['serve_siblings'] ) ) {
			return;
		}
		/*
		 * WordPress 6.9+ starts and closes the page output buffer itself and passes the finished HTML
		 * to this filter, so the plugin never opens an output buffer of its own.
		 */
		add_filter( 'wp_template_enhancement_output_buffer', array( __CLASS__, 'filter' ) );
	}

	public static function filter( $html ) {
		if ( strlen( $html ) < 100 || false === strpos( $html, '<' ) ) {
			return $html;
		}
		$up   = wp_get_upload_dir();
		$base = preg_replace( '#^https?:#', '', $up['baseurl'] );
		$normal  = '#(?:https?:)?' . preg_quote( $base, '#' ) . '/[^"\'\s<>(),\\\\]+?\.(?:jpe?g|png)(?![\w.])#i';
		$escaped = '#(?:https?:)?' . preg_quote( str_replace( '/', '\\/', $base ), '#' ) . '\\\\/[^"\'\s<>(),]+?\.(?:jpe?g|png)(?![\w.])#i';
		$cb = function ( $m ) use ( $base, $up ) {
			$url = str_replace( '\\/', '/', $m[0] );
			$rel = rawurldecode( substr( $url, strpos( $url, $base ) + strlen( $base ) + 1 ) );
			if ( ! isset( self::$cache[ $rel ] ) ) {
				self::$cache[ $rel ] = '';
				foreach ( array( 'webp', 'avif' ) as $e ) {
					if ( file_exists( $up['basedir'] . '/' . $rel . '.' . $e ) ) {
						self::$cache[ $rel ] = $e;
						break;
					}
				}
			}
			return self::$cache[ $rel ] ? $m[0] . '.' . self::$cache[ $rel ] : $m[0];
		};
		$out = preg_replace_callback( $normal, $cb, $html );
		$out = preg_replace_callback( $escaped, $cb, null === $out ? $html : $out );
		return null === $out ? $html : $out;
	}
}
