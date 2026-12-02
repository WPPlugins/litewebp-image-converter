<?php
defined( 'ABSPATH' ) || exit;

class LiteWebP_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_litewebp_selftest', array( __CLASS__, 'selftest' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_enqueue_media', array( __CLASS__, 'upload_assets' ) ); // media modal: Media Library, Gutenberg, Elementor …
		add_action( 'post-upload-ui', array( __CLASS__, 'upload_panel' ) );   // Media → Add New + media modal
	}

	public static function menu() {
		add_submenu_page( 'upload.php', LITEWEBP_NAME, 'LiteWebP', 'manage_options', 'litewebp', array( __CLASS__, 'page' ) );
	}

	public static function register() {
		register_setting( 'litewebp_group', LiteWebP_Settings::OPTION, array( 'sanitize_callback' => array( 'LiteWebP_Settings', 'sanitize' ) ) );
	}

	public static function assets( $hook ) {
		if ( 'media_page_litewebp' === $hook ) {
			wp_enqueue_style( 'litewebp-admin', LITEWEBP_URL . 'assets/admin.css', array(), LITEWEBP_VERSION );
			wp_enqueue_script( 'litewebp-bulk', LITEWEBP_URL . 'assets/bulk.js', array(), LITEWEBP_VERSION, true );
			wp_localize_script( 'litewebp-bulk', 'LITEWEBP_BULK', array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'litewebp_bulk' ) ) );
		}
		if ( 'media-new.php' === $hook ) {
			self::upload_assets();
		}
	}

	public static function upload_assets() {
		if ( wp_script_is( 'litewebp-upload', 'enqueued' ) || ! current_user_can( 'upload_files' ) ) {
			return;
		}
		wp_enqueue_style( 'litewebp-admin', LITEWEBP_URL . 'assets/admin.css', array(), LITEWEBP_VERSION );
		wp_enqueue_script( 'litewebp-upload', LITEWEBP_URL . 'assets/upload.js', array( 'jquery', 'wp-plupload' ), LITEWEBP_VERSION, true );
		wp_localize_script( 'litewebp-upload', 'LITEWEBP_UPLOAD', array( 'nonce' => wp_create_nonce( 'litewebp_upload' ) ) );
	}

	/** "This upload only" panel – appears under the drop zone. */
	public static function upload_panel() {
		if ( ! current_user_can( 'upload_files' ) ) {
			return;
		}
		$s = LiteWebP_Settings::get();
		?>
		<div class="litewebp-panel">
			<label class="litewebp-head"><input type="checkbox" class="litewebp-on"> <strong><?php echo esc_html( LITEWEBP_NAME ); ?></strong>
				— <?php esc_html_e( 'use different settings for this upload', 'litewebp-image-converter' ); ?></label>
			<div class="litewebp-fields" hidden>
				<label><?php esc_html_e( 'Convert to', 'litewebp-image-converter' ); ?>
					<select class="litewebp-f" data-k="format">
						<option value="keep"><?php esc_html_e( "Don't convert", 'litewebp-image-converter' ); ?></option>
						<?php foreach ( LiteWebP_Capabilities::writable_formats() as $k => $f ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['format'], $k ); ?>><?php echo esc_html( $f['label'] ); ?></option>
						<?php endforeach; ?>
					</select></label>
				<label><?php esc_html_e( 'Max width', 'litewebp-image-converter' ); ?>
					<input type="number" class="litewebp-f" data-k="width" min="0" placeholder="px" value="<?php echo $s['max_width'] ? (int) $s['max_width'] : ''; ?>"></label>
				<label><?php esc_html_e( 'Max height', 'litewebp-image-converter' ); ?>
					<input type="number" class="litewebp-f" data-k="height" min="0" placeholder="px" value="<?php echo $s['max_height'] ? (int) $s['max_height'] : ''; ?>"></label>
				<label><?php esc_html_e( 'When both set', 'litewebp-image-converter' ); ?>
					<select class="litewebp-f" data-k="fit">
						<option value="inside" <?php selected( $s['fit'], 'inside' ); ?>><?php esc_html_e( 'Fit inside', 'litewebp-image-converter' ); ?></option>
						<option value="cover" <?php selected( $s['fit'], 'cover' ); ?>><?php esc_html_e( 'Exact size (crop)', 'litewebp-image-converter' ); ?></option>
					</select></label>
				<label><?php esc_html_e( 'Quality', 'litewebp-image-converter' ); ?>
					<input type="number" class="litewebp-f" data-k="quality" min="1" max="100" value="<?php echo (int) $s['quality']; ?>"></label>
			</div>
		</div>
		<?php
	}

	/* ───────────── settings page ───────────── */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s   = LiteWebP_Settings::get();
		$cap = LiteWebP_Capabilities::report();
		$opt = LiteWebP_Settings::OPTION;
		$wf  = LiteWebP_Capabilities::writable_formats();
		$test = get_transient( 'litewebp_selftest_' . get_current_user_id() );
		?>
		<div class="wrap litewebp-wrap">
			<h1><?php echo esc_html( LITEWEBP_NAME ); ?> <small>v<?php echo esc_html( LITEWEBP_VERSION ); ?> · <?php echo esc_html( LITEWEBP_AUTHOR ); ?></small></h1>
			<p><?php esc_html_e( 'Converts, resizes and optimizes images as they are uploaded. Your original file is kept and the converted copy is used on the site.', 'litewebp-image-converter' ); ?></p>

			<form method="post" action="options.php">
				<?php settings_fields( 'litewebp_group' ); ?>
				<table class="form-table" role="presentation">
					<tr><th><?php esc_html_e( 'Convert on upload', 'litewebp-image-converter' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[enabled]" value="1" <?php checked( $s['enabled'] ); ?>> <?php esc_html_e( 'Enabled', 'litewebp-image-converter' ); ?></label></td></tr>
					<tr><th><?php esc_html_e( 'Output format', 'litewebp-image-converter' ); ?></th>
						<td><select name="<?php echo esc_attr( $opt ); ?>[format]">
							<?php foreach ( LiteWebP_Capabilities::FORMATS as $k => $f ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['format'], $k ); ?> <?php disabled( ! isset( $wf[ $k ] ) ); ?>>
									<?php echo esc_html( $f['label'] . ( isset( $wf[ $k ] ) ? '' : ' — ' . __( 'not supported by this server', 'litewebp-image-converter' ) ) ); ?></option>
							<?php endforeach; ?></select>
							<p class="description"><?php esc_html_e( 'WebP is the best all-round choice: much smaller than JPG/PNG, supported by all modern browsers.', 'litewebp-image-converter' ); ?></p></td></tr>
					<tr><th><?php esc_html_e( 'Quality', 'litewebp-image-converter' ); ?></th>
						<td><input type="number" min="1" max="100" name="<?php echo esc_attr( $opt ); ?>[quality]" value="<?php echo (int) $s['quality']; ?>" class="small-text">
							<label style="margin-left:16px"><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[lossless]" value="1" <?php checked( $s['lossless'] ); ?>> <?php esc_html_e( 'Lossless WebP (zero quality loss, larger files)', 'litewebp-image-converter' ); ?></label>
							<p class="description"><?php esc_html_e( '80–85 is visually identical to the original for most photos. JPG/AVIF at 85+ also keep full colour detail (4:4:4).', 'litewebp-image-converter' ); ?></p></td></tr>
					<tr><th><?php esc_html_e( 'Maximum dimensions', 'litewebp-image-converter' ); ?></th>
						<td><input type="number" min="0" name="<?php echo esc_attr( $opt ); ?>[max_width]" value="<?php echo (int) $s['max_width']; ?>" class="small-text"> ×
							<input type="number" min="0" name="<?php echo esc_attr( $opt ); ?>[max_height]" value="<?php echo (int) $s['max_height']; ?>" class="small-text"> px
							<select name="<?php echo esc_attr( $opt ); ?>[fit]">
								<option value="inside" <?php selected( $s['fit'], 'inside' ); ?>><?php esc_html_e( 'Fit inside (keep ratio)', 'litewebp-image-converter' ); ?></option>
								<option value="cover" <?php selected( $s['fit'], 'cover' ); ?>><?php esc_html_e( 'Exact size (crop to fill)', 'litewebp-image-converter' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( '0 = no limit. Leave one empty to keep the aspect ratio. Small images are never enlarged. Keeping this at 2560 makes big photos convert much faster and avoids upload timeouts on shared hosting.', 'litewebp-image-converter' ); ?></p>
							<p><label><?php esc_html_e( 'Safety limit: skip conversion above', 'litewebp-image-converter' ); ?> <input type="number" min="0" name="<?php echo esc_attr( $opt ); ?>[max_mp]" value="<?php echo (int) $s['max_mp']; ?>" class="small-text"> <?php esc_html_e( 'megapixels (the image is then uploaded unchanged). 0 = off.', 'litewebp-image-converter' ); ?></label></p></td></tr>
					<tr><th><?php esc_html_e( 'Convert these uploads', 'litewebp-image-converter' ); ?></th>
						<td><?php foreach ( LiteWebP_Settings::SOURCES as $k => $label ) : ?>
							<label style="display:block"><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[sources][]" value="<?php echo esc_attr( $k ); ?>" <?php checked( in_array( $k, $s['sources'], true ) ); ?>> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'SVG, PDF, video and animated images are never touched.', 'litewebp-image-converter' ); ?></p></td></tr>
					<tr><th><?php esc_html_e( 'Originals', 'litewebp-image-converter' ); ?></th>
						<td>
							<label style="display:block"><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[keep_original]" value="1" <?php checked( $s['keep_original'] ); ?>> <?php esc_html_e( 'Keep the original file (linked from the attachment screen)', 'litewebp-image-converter' ); ?></label>
							<label style="display:block"><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[only_if_smaller]" value="1" <?php checked( $s['only_if_smaller'] ); ?>> <?php esc_html_e( 'Use the original if the converted copy is not smaller (when not resizing)', 'litewebp-image-converter' ); ?></label>
							<label style="display:block"><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[recompress_same]" value="1" <?php checked( $s['recompress_same'] ); ?>> <?php esc_html_e( 'Re-compress when the format is already the target (e.g. JPG → JPG). Off = untouched unless resizing.', 'litewebp-image-converter' ); ?></label>
						</td></tr>
					<tr><th><?php esc_html_e( 'Existing images', 'litewebp-image-converter' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[serve_siblings]" value="1" <?php checked( $s['serve_siblings'] ); ?>> <?php esc_html_e( 'On the website, show the converted copy (.webp / .avif) of older images when one exists — works for Elementor too, no content is changed.', 'litewebp-image-converter' ); ?></label>
							<?php if ( ! function_exists( 'wp_start_template_enhancement_output_buffer' ) ) : ?>
								<p class="description"><?php esc_html_e( 'This option needs WordPress 6.9 or newer.', 'litewebp-image-converter' ); ?></p>
							<?php endif; ?></td></tr>
					<tr><th><?php esc_html_e( 'Metadata & colour', 'litewebp-image-converter' ); ?></th>
						<td>
							<label style="display:block"><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[strip_metadata]" value="1" <?php checked( $s['strip_metadata'] ); ?>> <?php esc_html_e( 'Remove EXIF / GPS data (smaller files, better privacy)', 'litewebp-image-converter' ); ?></label>
							<label style="display:block"><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[keep_icc]" value="1" <?php checked( $s['keep_icc'] ); ?>> <?php esc_html_e( 'Keep colour profile (accurate colours)', 'litewebp-image-converter' ); ?></label>
							<label style="display:block"><?php esc_html_e( 'Background for transparent images → JPG', 'litewebp-image-converter' ); ?> <input type="color" name="<?php echo esc_attr( $opt ); ?>[background]" value="<?php echo esc_attr( $s['background'] ); ?>"></label>
						</td></tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<hr>
			<h2><?php esc_html_e( 'Convert existing images', 'litewebp-image-converter' ); ?></h2>
			<?php $st = LiteWebP_Bulk::stats(); ?>
			<p><?php esc_html_e( 'Creates a converted copy next to each older JPG/PNG (photo.jpg → photo.jpg.webp, plus all its thumbnail sizes) using the saved settings. Original files, URLs and page content are NOT changed, and you can undo it at any time. Uses the saved output format (WebP or AVIF) and quality; dimensions stay identical so layouts never shift.', 'litewebp-image-converter' ); ?></p>
			<?php /* translators: 1: number of images, 2: size before, 3: size after. */ ?>
			<p class="litewebp-bulk-stats"><?php echo esc_html( sprintf( __( 'Converted so far: %1$d images — %2$s → %3$s', 'litewebp-image-converter' ), $st['attachments'], size_format( $st['in'] ), size_format( $st['out'] ) ) ); ?></p>
			<p><button type="button" class="button button-primary" id="litewebp-bulk-start"><?php esc_html_e( 'Convert existing images', 'litewebp-image-converter' ); ?></button>
				<button type="button" class="button" id="litewebp-bulk-stop" hidden><?php esc_html_e( 'Stop', 'litewebp-image-converter' ); ?></button>
				<button type="button" class="button" id="litewebp-bulk-clean"><?php esc_html_e( 'Undo: delete all converted copies', 'litewebp-image-converter' ); ?></button></p>
			<div class="litewebp-progress" hidden><div class="litewebp-bar"><span></span></div></div>
			<p id="litewebp-bulk-msg" class="description"></p>

			<hr>
			<h2><?php esc_html_e( 'Server check', 'litewebp-image-converter' ); ?></h2>
			<table class="widefat striped litewebp-table" style="max-width:720px"><tbody>
				<tr><td><?php esc_html_e( 'Image engine in use', 'litewebp-image-converter' ); ?></td><td><strong><?php echo esc_html( $cap['engine'] ); ?></strong>
					<?php if ( 'GD' === $cap['engine'] ) : ?><br><span class="description"><?php esc_html_e( 'GD works, but Imagick gives better resize quality and more formats. Ask your host to enable Imagick.', 'litewebp-image-converter' ); ?></span><?php endif; ?></td></tr>
				<?php foreach ( LiteWebP_Capabilities::FORMATS as $k => $f ) : ?>
					<?php /* translators: %s: image format name, e.g. WebP. */ ?>
					<tr><td><?php echo esc_html( sprintf( __( 'Can write %s', 'litewebp-image-converter' ), $f['label'] ) ); ?></td><td><span class="dashicons <?php echo esc_attr( $cap['formats'][ $k ] ? 'dashicons-yes-alt litewebp-ok' : 'dashicons-dismiss litewebp-no' ); ?>"></span><span class="screen-reader-text"><?php echo $cap['formats'][ $k ] ? esc_html__( 'Yes', 'litewebp-image-converter' ) : esc_html__( 'No', 'litewebp-image-converter' ); ?></span></td></tr>
				<?php endforeach; ?>
				<tr><td>HEIC / TIFF <?php esc_html_e( 'input', 'litewebp-image-converter' ); ?></td><td>HEIC <span class="dashicons <?php echo esc_attr( $cap['heic_read'] ? 'dashicons-yes-alt litewebp-ok' : 'dashicons-dismiss litewebp-no' ); ?>"></span> · TIFF <span class="dashicons <?php echo esc_attr( $cap['tiff_read'] ? 'dashicons-yes-alt litewebp-ok' : 'dashicons-dismiss litewebp-no' ); ?>"></span></td></tr>
				<tr><td>PHP / memory / time / upload</td><td><?php echo esc_html( $cap['php'] . ' · ' . $cap['memory_limit'] . ' · ' . $cap['max_exec'] . 's · ' . $cap['upload_max'] ); ?></td></tr>
			</tbody></table>
			<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=litewebp_selftest' ), 'litewebp_selftest' ) ); ?>"><?php esc_html_e( 'Run self-test', 'litewebp-image-converter' ); ?></a></p>
			<?php if ( $test ) : ?>
				<table class="widefat striped" style="max-width:720px"><thead><tr><th><?php esc_html_e( 'Format', 'litewebp-image-converter' ); ?></th><th><?php esc_html_e( 'Result', 'litewebp-image-converter' ); ?></th></tr></thead><tbody>
				<?php foreach ( $test as $row ) : ?>
					<?php if ( ! isset( $row[2] ) ) { continue; } ?>
					<tr><td><?php echo esc_html( $row[0] ); ?></td><td><span class="dashicons <?php echo esc_attr( $row[1] ? 'dashicons-yes-alt litewebp-ok' : 'dashicons-dismiss litewebp-no' ); ?>"></span> <?php echo esc_html( $row[2] ); ?></td></tr>
				<?php endforeach; ?>
				</tbody></table>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Recent conversions', 'litewebp-image-converter' ); ?></h2>
			<?php $log = get_option( 'litewebp_log', array() ); ?>
			<?php if ( ! $log ) : ?><p class="description"><?php esc_html_e( 'Nothing yet — upload an image.', 'litewebp-image-converter' ); ?></p><?php else : ?>
			<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'When', 'litewebp-image-converter' ); ?></th><th><?php esc_html_e( 'File', 'litewebp-image-converter' ); ?></th><th><?php esc_html_e( 'Conversion', 'litewebp-image-converter' ); ?></th><th><?php esc_html_e( 'Size', 'litewebp-image-converter' ); ?></th><th><?php esc_html_e( 'Result', 'litewebp-image-converter' ); ?></th></tr></thead><tbody>
				<?php foreach ( $log as $r ) : ?><tr>
					<td><?php echo esc_html( human_time_diff( $r['t'] ) . ' ' . __( 'ago', 'litewebp-image-converter' ) ); ?></td>
					<td><?php echo esc_html( $r['name'] ); ?></td>
					<td><?php echo esc_html( strtoupper( $r['from'] ) . ' → ' . strtoupper( $r['to'] ) . ( $r['w'] ? ' · ' . $r['w'] . '×' . $r['h'] : '' ) ); ?></td>
					<td><?php echo $r['in'] ? esc_html( size_format( $r['in'] ) . ' → ' . size_format( $r['out'] ) ) : '—'; ?></td>
					<td><?php echo esc_html( $r['status'] ); ?></td></tr><?php endforeach; ?>
			</tbody></table><?php endif; ?>
		</div>
		<?php
	}

	/** Converts a generated test image to every supported format. */
	public static function selftest() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden' );
		}
		check_admin_referer( 'litewebp_selftest' );
		$src = wp_tempnam( 'litewebp-test.png' );
		if ( LiteWebP_Capabilities::has_gd() ) {
			$im = imagecreatetruecolor( 320, 200 );
			for ( $x = 0; $x < 320; $x += 4 ) {
				imagefilledrectangle( $im, $x, 0, $x + 3, 200, imagecolorallocate( $im, $x % 256, 120, 255 - ( $x % 256 ) ) );
			}
			imagepng( $im, $src );
		} else {
			$im = new Imagick();
			$im->newPseudoImage( 320, 200, 'gradient:#3a7bd5-#f5a623' );
			$im->setImageFormat( 'png' );
			file_put_contents( $src, $im->getImageBlob() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- own temp file
		}
		$rows = array();
		foreach ( LiteWebP_Capabilities::FORMATS as $k => $f ) {
			$engine = LiteWebP_Engine_Factory::make( $k );
			if ( ! LiteWebP_Capabilities::can_write( $k ) ) {
				$rows[] = array( $f['label'], false, __( 'not supported by this server', 'litewebp-image-converter' ) );
				continue;
			}
			$dest = wp_tempnam( 'litewebp-out' );
			$r    = $engine->convert( $src, $dest, $k, array( 'quality' => 85, 'lossless' => 0, 'max_width' => 160, 'max_height' => 0, 'fit' => 'inside', 'strip_metadata' => 1, 'keep_icc' => 1, 'background' => '#ffffff' ) );
			if ( is_wp_error( $r ) ) {
				$rows[] = array( $f['label'], false, $r->get_error_message() );
			} else {
				$rows[] = array( $f['label'], true, sprintf( '%s — %d×%d, %s', $engine->name(), $r['width'], $r['height'], size_format( filesize( $dest ) ) ) );
			}
			wp_delete_file( $dest );
		}
		wp_delete_file( $src );
		set_transient( 'litewebp_selftest_' . get_current_user_id(), $rows, 300 );
		wp_safe_redirect( admin_url( 'upload.php?page=litewebp' ) );
		exit;
	}
}
