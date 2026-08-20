<?php
/**
 * Plugin Name:       Bulk Media Uploader by Anupress
 * Plugin URI:        https://anupress.com/tools/bulk-media-upload/
 * Description:       Import 1000+ images at once from a ZIP + CSV. Full metadata (title, alt, caption, description), remote URL support with allowlist, auto-attach to posts, auto-generate alt text. 100% free.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Anupress
 * Author URI:        https://anupress.com/tools/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bulk-media-uploader-anupress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ABMU_VERSION',    '1.0.0' );
define( 'ABMU_FILE',       __FILE__ );
define( 'ABMU_DIR',        plugin_dir_path( __FILE__ ) );
define( 'ABMU_URL',        plugin_dir_url( __FILE__ ) );
define( 'ABMU_SLUG',       'abmu' );
define( 'ABMU_JOB_PREFIX', 'abmu_job_' );
define( 'ABMU_TMP_DIRNAME', 'abmu-tmp' );

require_once ABMU_DIR . 'includes/class-csv-parser.php';
require_once ABMU_DIR . 'includes/class-zip-handler.php';
require_once ABMU_DIR . 'includes/class-importer.php';
require_once ABMU_DIR . 'includes/class-ajax.php';
require_once ABMU_DIR . 'includes/class-admin.php';

function abmu_boot() {
	Anupress_BMU_Admin::instance();
	Anupress_BMU_Ajax::instance();
	add_action( 'abmu_cleanup_stale_jobs', array( 'Anupress_BMU_Ajax', 'cleanup_stale_jobs' ) );
}
add_action( 'plugins_loaded', 'abmu_boot' );

register_activation_hook( __FILE__, 'abmu_activate' );
function abmu_activate() {
	$uploads = wp_upload_dir();
	$tmp     = trailingslashit( $uploads['basedir'] ) . ABMU_TMP_DIRNAME;
	if ( ! file_exists( $tmp ) ) {
		wp_mkdir_p( $tmp );
	}
	$htaccess = $tmp . '/.htaccess';
	if ( ! file_exists( $htaccess ) ) {
		@file_put_contents( $htaccess, "Options -Indexes\nDeny from all\n" );
	}
	$index = $tmp . '/index.html';
	if ( ! file_exists( $index ) ) {
		@file_put_contents( $index, '' );
	}
	if ( ! wp_next_scheduled( 'abmu_cleanup_stale_jobs' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'abmu_cleanup_stale_jobs' );
	}
}

register_deactivation_hook( __FILE__, 'abmu_deactivate' );
function abmu_deactivate() {
	$ts = wp_next_scheduled( 'abmu_cleanup_stale_jobs' );
	if ( $ts ) {
		wp_unschedule_event( $ts, 'abmu_cleanup_stale_jobs' );
	}
}
