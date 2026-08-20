<?php
/**
 * Fires when the plugin is deleted from the WordPress admin.
 * Cleans up all plugin options and any leftover temp directories.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) exit;

global $wpdb;

// Delete all job rows.
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'abmu_job_%'" );

// Delete plugin settings.
delete_option( 'abmu_url_allowlist' );

// Remove the temp folder inside uploads/, if empty.
$uploads = wp_upload_dir();
if ( ! empty( $uploads['basedir'] ) ) {
	$tmp = trailingslashit( $uploads['basedir'] ) . 'abmu-tmp';
	if ( is_dir( $tmp ) ) {
		abmu_rrmdir( $tmp );
	}
}

// Clear the scheduled cleanup event.
$ts = wp_next_scheduled( 'abmu_cleanup_stale_jobs' );
if ( $ts ) {
	wp_unschedule_event( $ts, 'abmu_cleanup_stale_jobs' );
}

function abmu_rrmdir( $dir ) {
	if ( ! is_dir( $dir ) ) return;
	$items = @scandir( $dir );
	if ( ! is_array( $items ) ) return;
	foreach ( $items as $item ) {
		if ( $item === '.' || $item === '..' ) continue;
		$p = $dir . DIRECTORY_SEPARATOR . $item;
		if ( is_dir( $p ) ) abmu_rrmdir( $p );
		else @unlink( $p );
	}
	@rmdir( $dir );
}
