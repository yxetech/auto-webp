<?php
/**
 * Plugin Name: Auto WebP
 * Description: Automatically converts newly uploaded JPG and PNG images to WebP and deletes the original JPG/PNG to save server storage. Settings are under Settings -> Media.
 * Version:     1.0.0
 * Author:      YXETech
 * Author URI:  https://yxetech.net
 * Plugin URI:  https://github.com/YXETECH/auto-webp
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * ============================================================================
 * AUTO WEBP - PLAIN-ENGLISH GUIDE
 * ============================================================================
 *
 * WHAT IT DOES
 *   When a JPG/JPEG or PNG is uploaded to the Media Library, this plugin:
 *     1. Converts it to a .webp file using WordPress's built-in image editor
 *        (PHP GD with WebP support, or Imagick if it is enabled).
 *     2. Deletes the original .jpg/.png from disk (only the .webp is kept).
 *     3. Tells WordPress the file is now the .webp, so the attachment and all
 *        thumbnail sizes are .webp too.
 *   PNG transparency is kept. Files that are already .webp, plus SVG, GIF,
 *   and non-image files, are left alone.
 *   Only NEW uploads are converted. Images already in the Media Library are
 *   not touched.
 *
 * WHERE TO CHANGE SETTINGS
 *   WordPress Admin -> Settings -> Media -> "Auto WebP" section:
 *     - Enable automatic WebP conversion (on by default)
 *     - WebP quality, 1-100 (82 by default; higher = better quality, bigger file)
 *     - Keep the original if the WebP would be larger (on by default)
 *
 * EMERGENCY KILL SWITCH
 *   If anything goes wrong with uploads, add this line to wp-config.php
 *   (above the line that says "stop editing"):
 *       define( 'AUTO_WEBP_DISABLED', true );
 *   Uploads then behave exactly as they did before this plugin.
 *   You can also deactivate the plugin under Plugins, or rename its folder:
 *       wp-content/plugins/auto-webp  ->  auto-webp.off
 *
 * IF CONVERSION FAILS
 *   The original JPG/PNG is kept and the upload still succeeds. The reason is
 *   written to the PHP error log with the prefix [Auto WebP].
 *   (Logging only happens when WordPress debug logging is on, or always for
 *   real failures.)
 *
 * SAFETY
 *   No external services, no API keys, no cost. Everything runs on this server.
 *   Uninstalling the plugin removes its settings but never deletes images.
 * ============================================================================
 */

// Stop anyone opening this file directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Name of the database option that stores our three settings. */
define( 'AUTO_WEBP_OPTION', 'auto_webp_settings' );

/**
 * Returns the saved settings, filled in with defaults for anything missing.
 *
 * @return array{enabled:bool, quality:int, keep_if_larger:bool}
 */
function auto_webp_get_settings() {
	$defaults = array(
		'enabled'        => true, // Convert new JPG/PNG uploads.
		'quality'        => 82,   // WebP quality 1-100.
		'keep_if_larger' => true, // Keep original if WebP ends up bigger.
	);
	$saved = get_option( AUTO_WEBP_OPTION, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	$settings = array_merge( $defaults, $saved );

	$settings['enabled']        = (bool) $settings['enabled'];
	$settings['keep_if_larger'] = (bool) $settings['keep_if_larger'];
	$settings['quality']        = max( 1, min( 100, (int) $settings['quality'] ) );

	return $settings;
}

/**
 * Is the plugin switched off by the wp-config.php kill switch?
 *
 * @return bool
 */
function auto_webp_is_killed() {
	return defined( 'AUTO_WEBP_DISABLED' ) && AUTO_WEBP_DISABLED;
}

/**
 * Write a short note to the PHP error log (never includes anything sensitive).
 *
 * @param string $message Plain-English message.
 */
function auto_webp_log( $message ) {
	error_log( '[Auto WebP] ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
}

/**
 * Main job: convert a just-uploaded JPG/PNG to WebP and remove the original.
 *
 * Runs on the "wp_handle_upload" filter, which WordPress calls right after a
 * file has been saved into wp-content/uploads and BEFORE WordPress creates the
 * attachment and thumbnail sizes. So WordPress sees only the .webp file.
 *
 * @param array $upload Keys: 'file' (server path), 'url', 'type' (MIME type).
 * @return array The (possibly changed) upload array.
 */
function auto_webp_convert_upload( $upload ) {
	// 0. Bail out early if switched off, or if WordPress reported an upload error.
	if ( auto_webp_is_killed() || ! is_array( $upload ) || ! empty( $upload['error'] ) ) {
		return $upload;
	}
	$settings = auto_webp_get_settings();
	if ( ! $settings['enabled'] ) {
		return $upload;
	}
	if ( empty( $upload['file'] ) || empty( $upload['type'] ) || ! file_exists( $upload['file'] ) ) {
		return $upload;
	}

	// 1. Only JPG/JPEG and PNG. Everything else (WebP, GIF, SVG, PDF...) is skipped.
	$convertible = array( 'image/jpeg', 'image/png' );
	if ( ! in_array( $upload['type'], $convertible, true ) ) {
		return $upload;
	}
	$original_path = $upload['file'];
	$extension     = strtolower( pathinfo( $original_path, PATHINFO_EXTENSION ) );
	if ( ! in_array( $extension, array( 'jpg', 'jpeg', 'png' ), true ) ) {
		return $upload;
	}

	// 1b. Skip animated PNGs (APNG) so the animation is not lost.
	if ( 'image/png' === $upload['type'] && auto_webp_is_animated_png( $original_path ) ) {
		return $upload;
	}

	// 2. Check the server can actually write WebP.
	if ( ! wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
		auto_webp_log( 'Server image library cannot write WebP; kept original ' . basename( $original_path ) );
		return $upload;
	}

	// 3. Load the image with WordPress's image editor (GD or Imagick).
	$editor = wp_get_image_editor( $original_path );
	if ( is_wp_error( $editor ) ) {
		auto_webp_log( 'Could not open ' . basename( $original_path ) . ': ' . $editor->get_error_message() );
		return $upload;
	}
	$editor->set_quality( $settings['quality'] );

	// 4. Pick a free .webp file name in the same folder (adds -1, -2... if needed).
	$directory = dirname( $original_path );
	$base_name = pathinfo( $original_path, PATHINFO_FILENAME ) . '.webp';
	$webp_name = wp_unique_filename( $directory, $base_name );
	$webp_path = trailingslashit( $directory ) . $webp_name;

	// 5. Save as WebP. WordPress keeps PNG transparency automatically.
	$saved = $editor->save( $webp_path, 'image/webp' );
	if ( is_wp_error( $saved ) || empty( $saved['path'] ) || ! file_exists( $saved['path'] ) ) {
		$reason = is_wp_error( $saved ) ? $saved->get_error_message() : 'file not written';
		auto_webp_log( 'Conversion failed for ' . basename( $original_path ) . ': ' . $reason . '. Original kept.' );
		if ( file_exists( $webp_path ) ) {
			wp_delete_file( $webp_path );
		}
		return $upload;
	}
	$webp_path = $saved['path']; // The editor may adjust the name slightly.

	// 6. Optional: if the WebP is bigger than the original, keep the original.
	$original_size = filesize( $original_path );
	$webp_size     = filesize( $webp_path );
	if ( $settings['keep_if_larger'] && $webp_size >= $original_size ) {
		wp_delete_file( $webp_path );
		return $upload;
	}

	// 7. Delete the original JPG/PNG. If that fails, undo and keep the original.
	wp_delete_file( $original_path );
	if ( file_exists( $original_path ) ) {
		auto_webp_log( 'Could not delete original ' . basename( $original_path ) . '; kept original.' );
		wp_delete_file( $webp_path );
		return $upload;
	}

	// 8. Tell WordPress the uploaded file is now the .webp.
	$upload['file'] = $webp_path;
	$upload['type'] = 'image/webp';
	if ( ! empty( $upload['url'] ) ) {
		$upload['url'] = trailingslashit( dirname( $upload['url'] ) ) . basename( $webp_path );
	}

	return $upload;
}
// Priority 20: run after most other upload filters.
add_filter( 'wp_handle_upload', 'auto_webp_convert_upload', 20 );
// Also cover images added by code/imports (for example WP-CLI "media import").
add_filter( 'wp_handle_sideload', 'auto_webp_convert_upload', 20 );

/**
 * Detect an animated PNG by looking for the "acTL" chunk near the start.
 *
 * @param string $path File path.
 * @return bool
 */
function auto_webp_is_animated_png( $path ) {
	$handle = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen
	if ( ! $handle ) {
		return false;
	}
	$head = fread( $handle, 4096 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
	fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	if ( false === $head ) {
		return false;
	}
	// In a normal PNG, image data ("IDAT") comes before any animation chunk.
	$actl = strpos( $head, 'acTL' );
	$idat = strpos( $head, 'IDAT' );
	return ( false !== $actl && ( false === $idat || $actl < $idat ) );
}

/* ==========================================================================
 * SETTINGS SCREEN: Settings -> Media -> "Auto WebP"
 * ========================================================================== */

/**
 * Register the setting, section, and three fields on the Media settings page.
 */
function auto_webp_register_settings() {
	register_setting(
		'media',
		AUTO_WEBP_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'auto_webp_sanitize_settings',
			'default'           => array(),
		)
	);

	add_settings_section(
		'auto_webp_section',
		'Auto WebP',
		'auto_webp_section_text',
		'media'
	);

	add_settings_field( 'auto_webp_enabled', 'Automatic conversion', 'auto_webp_field_enabled', 'media', 'auto_webp_section' );
	add_settings_field( 'auto_webp_quality', 'WebP quality', 'auto_webp_field_quality', 'media', 'auto_webp_section' );
	add_settings_field( 'auto_webp_keep_if_larger', 'Larger WebP files', 'auto_webp_field_keep_if_larger', 'media', 'auto_webp_section' );
}
add_action( 'admin_init', 'auto_webp_register_settings' );

/**
 * Clean the settings when the form is saved.
 *
 * @param mixed $input Raw form values.
 * @return array
 */
function auto_webp_sanitize_settings( $input ) {
	$input = is_array( $input ) ? $input : array();
	return array(
		'enabled'        => ! empty( $input['enabled'] ),
		'quality'        => isset( $input['quality'] ) ? max( 1, min( 100, (int) $input['quality'] ) ) : 82,
		'keep_if_larger' => ! empty( $input['keep_if_larger'] ),
	);
}

/** Short explanation shown under the section heading. */
function auto_webp_section_text() {
	echo '<p>Converts newly uploaded JPG and PNG images to WebP and deletes the original JPG/PNG to save storage. Already-uploaded images are not changed.</p>';
	if ( auto_webp_is_killed() ) {
		echo '<p><strong>Note:</strong> Conversion is currently switched off by <code>AUTO_WEBP_DISABLED</code> in wp-config.php.</p>';
	}
	if ( ! wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
		echo '<p><strong>Warning:</strong> This server cannot write WebP images, so uploads will be kept as-is.</p>';
	}
}

/** Checkbox: enable/disable. */
function auto_webp_field_enabled() {
	$s = auto_webp_get_settings();
	printf(
		'<label><input type="checkbox" name="%1$s[enabled]" value="1" %2$s> Enable automatic WebP conversion for new JPG/PNG uploads</label>',
		esc_attr( AUTO_WEBP_OPTION ),
		checked( $s['enabled'], true, false )
	);
}

/** Number box: quality. */
function auto_webp_field_quality() {
	$s = auto_webp_get_settings();
	printf(
		'<input type="number" min="1" max="100" step="1" class="small-text" name="%1$s[quality]" value="%2$d"> <p class="description">1 to 100. Default 82. Higher = better quality but larger files.</p>',
		esc_attr( AUTO_WEBP_OPTION ),
		(int) $s['quality']
	);
}

/** Checkbox: keep original if WebP is larger. */
function auto_webp_field_keep_if_larger() {
	$s = auto_webp_get_settings();
	printf(
		'<label><input type="checkbox" name="%1$s[keep_if_larger]" value="1" %2$s> Keep the original JPG/PNG if the WebP version would be larger</label>',
		esc_attr( AUTO_WEBP_OPTION ),
		checked( $s['keep_if_larger'], true, false )
	);
}

/**
 * When the plugin is deleted from the Plugins screen, remove its settings.
 * Images are never deleted.
 */
function auto_webp_uninstall() {
	delete_option( AUTO_WEBP_OPTION );
}
register_uninstall_hook( __FILE__, 'auto_webp_uninstall' );
