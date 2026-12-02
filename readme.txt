=== LiteWebP Image Converter ===
Contributors: vishalsirka
Tags: webp, avif, image converter, resize images, optimize images
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.2.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Convert, resize and optimize images on upload to WebP, AVIF, JPG or PNG. Choose the format and size per upload. Originals kept by default.

== Description ==

LiteWebP Image Converter converts and resizes images **at the moment you upload them**, and lets you choose the format and size for each upload without touching your global settings.

**What makes it different**

* **Per-upload control.** A small panel under the upload drop zone (Media > Add New, and the media modal used by Gutenberg and Elementor) lets you pick the format, maximum width/height, crop mode and quality for just that upload. Perfect for "these 80 photos at 1600 px WebP, then 3 hero images at 2560 px JPG".
* **Originals are kept by default.** The converted copy is used on the site and the original stays in your uploads folder, linked from the attachment screen. You can switch this off in the settings if you prefer to save disk space.
* **Safe for existing sites.** "Convert existing images" creates converted copies next to your older JPG/PNG files. It does not rewrite your posts, URLs or Elementor data, and one click removes all copies again.
* **Tells you what your hosting can do.** A server check and self-test show which formats (WebP, AVIF) really work on your server, and a log of recent conversions shows exactly what happened, including the reason if a request ran out of memory or time.

**Features**

* Convert uploaded JPG, PNG, GIF, BMP or TIFF (and HEIC where your server supports it) to WebP, AVIF, JPG or PNG.
* Maximum width and height: fit inside (keeps the ratio) or exact size with crop. Small images are never enlarged.
* Quality stays high: Lanczos resizing, 4:4:4 JPEG at high quality, optional lossless WebP, colour profiles kept, automatic rotation from EXIF data.
* Never blocks an upload. If a conversion fails, the original file is uploaded as usual.

**How it works**

When you upload an image, the plugin creates the converted file, keeps your original in the uploads folder (unless you turn that off), and uses the converted file in the Media Library. The attachment screen shows how much space was saved and links to the original.

It uses PHP's Imagick extension when available (best quality and more formats) and falls back to GD. SVG, PDF, video and animated images are never touched.

**No limits, no upsells**

All features are included and free. There are no usage quotas, trials, license keys or locked features.

**Privacy**

The plugin does not collect any data and does not connect to any external service. All images are processed on your own server.

== Installation ==

1. Upload the `litewebp-image-converter` folder to `/wp-content/plugins/`, or install the ZIP via Plugins > Add New > Upload Plugin.
2. Activate the plugin.
3. Open Media > LiteWebP to choose the output format, quality and maximum dimensions.
4. Upload images as usual.

== Frequently Asked Questions ==

= Does it keep my original images? =

By default, yes. The original file stays in your uploads folder and is linked from the attachment screen. You can turn this off under Media > LiteWebP > Originals.

= An upload failed with "The server cannot process the image". =

This WordPress message means the request ran out of time or memory. Keep the maximum dimensions at 2560 px (the default), which makes large photos much faster to process. Check Media > LiteWebP > Recent conversions: if a crash happened, the reason is shown there. You may also need to ask your host for a higher `memory_limit` and `max_execution_time`.

= Which formats does my server support? =

Open Media > LiteWebP and look at the Server check section. Use Run self-test to verify each format really works on your hosting. AVIF needs a server with AVIF encoding support.

= Will it change my existing pages? =

No. "Convert existing images" only creates additional files. Showing the converted copies on the website needs WordPress 6.9 or newer. Pages, URLs and Elementor data are not rewritten. If a converted copy exists, the website shows it; use the Undo button to remove all copies.

= Does it work with Elementor? =

Yes. Elementor uses the normal WordPress media library and uploader, and the front-end replacement also covers URLs stored in Elementor data. Images inside Elementor's generated CSS files are not replaced.

= Does it support animated GIFs? =

Animated GIFs and animated WebP are left unchanged.

= What happens to the converted copies if I uninstall the plugin? =

Settings are removed. Converted files stay in your uploads folder. Use the Undo button before uninstalling if you want them deleted.

== Screenshots ==

1. Settings page: output format, quality and maximum dimensions.
2. Per-upload override panel on the Media > Add New screen.
3. Server check, self-test and recent conversions.

== Changelog ==

= 1.2.4 =
* Front-end image replacement now uses the WordPress 6.9 template output buffer API instead of a custom output buffer.
* Upload overrides are protected by a nonce; every AJAX action checks nonce and capability itself.
* Readme clarified.

= 1.2.3 =
* Removed the optional plugin website link from the plugin header.

= 1.2.2 =
* Text domain now matches the plugin directory slug (litewebp-image-converter).

= 1.2.1 =
* Status icons now use WordPress Dashicons instead of emoji, so they display correctly everywhere.

= 1.2.0 =
* Renamed to LiteWebP Image Converter and prepared for the WordPress.org directory (coding standards, security hardening).
* Settings and data from early test versions are imported automatically.

= 1.1.0 =
* New: Convert existing images tool with front-end replacement and one-click undo.
* Fix: WebP speed setting for large images.

= 1.0.1 =
* Default 2560 px limit, faster decoding of big JPGs, megapixel safety limit, crash diagnostics in the log.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.2.4 =
Security and compatibility improvements.

= 1.2.3 =
No functional changes.

= 1.2.2 =
Internal translation fix only.

= 1.2.1 =
Minor admin display fix.

= 1.2.0 =
New name and directory-ready release. Your existing settings are kept.
