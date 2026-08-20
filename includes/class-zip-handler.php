<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Extracts an uploaded ZIP into a per-job temp folder,
 * builds a filename → full-path index, and enforces a
 * short allowed-extension whitelist.
 */
class Anupress_BMU_Zip_Handler {

	const ALLOWED_EXT = array( 'jpg', 'jpeg', 'png', 'gif', 'webp' );

	public static function tmp_root() {
		$uploads = wp_upload_dir();
		return trailingslashit( $uploads['basedir'] ) . ABMU_TMP_DIRNAME;
	}

	public static function job_dir( $job_id ) {
		$job_id = preg_replace( '/[^a-z0-9_-]/i', '', $job_id );
		return trailingslashit( self::tmp_root() ) . $job_id;
	}

	/**
	 * Extract $zip_path into a fresh subfolder under tmp_root/$job_id/.
	 * Returns array: [ 'dir' => '/abs/path/', 'index' => [ basename => abs_path, ... ], 'count' => n ]
	 * or WP_Error.
	 */
	public static function extract( $zip_path, $job_id ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'abmu_no_ziparchive', __( 'PHP ZipArchive extension is not available on this server.', 'bulk-media-uploader-anupress' ) );
		}
		if ( ! is_readable( $zip_path ) ) {
			return new WP_Error( 'abmu_zip_unreadable', __( 'ZIP file is not readable.', 'bulk-media-uploader-anupress' ) );
		}

		$dir = self::job_dir( $job_id );
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'abmu_mkdir_fail', __( 'Could not create temporary folder for the ZIP.', 'bulk-media-uploader-anupress' ) );
		}

		$zip = new ZipArchive();
		if ( $zip->open( $zip_path ) !== true ) {
			return new WP_Error( 'abmu_zip_open_fail', __( 'Could not open the ZIP archive. It may be corrupted.', 'bulk-media-uploader-anupress' ) );
		}

		$index    = array();
		$dupes    = array();
		$skipped  = 0;
		$total    = $zip->numFiles;

		for ( $i = 0; $i < $total; $i++ ) {
			$stat = $zip->statIndex( $i );
			if ( ! $stat ) continue;
			$name = $stat['name'];

			// Skip directories, macOS junk, hidden files, and any path traversal attempt.
			if ( substr( $name, -1 ) === '/' ) continue;
			if ( strpos( $name, '__MACOSX' ) === 0 || strpos( $name, '/__MACOSX' ) !== false ) continue;
			$base = basename( $name );
			if ( $base === '' || $base[0] === '.' ) continue;
			if ( strpos( $name, '..' ) !== false ) continue;

			$ext = strtolower( pathinfo( $base, PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, self::ALLOWED_EXT, true ) ) {
				$skipped++;
				continue;
			}

			// Flatten: extract directly into $dir/basename (ignore subfolders).
			$target = trailingslashit( $dir ) . self::safe_name( $base );

			// Handle duplicate basenames by appending -1, -2, …
			$final = self::unique_path( $target );
			$stream = $zip->getStream( $name );
			if ( ! $stream ) { $skipped++; continue; }
			$out = @fopen( $final, 'wb' );
			if ( ! $out ) { fclose( $stream ); $skipped++; continue; }
			while ( ! feof( $stream ) ) {
				fwrite( $out, fread( $stream, 8192 ) );
			}
			fclose( $stream );
			fclose( $out );

			$key = basename( $final );
			if ( isset( $index[ $key ] ) ) {
				$dupes[] = $key;
			}
			$index[ $key ] = $final;
			// Also index by original basename (before uniqueification) so CSV filename→file matches.
			$orig_key = basename( $target );
			if ( ! isset( $index[ $orig_key ] ) ) {
				$index[ $orig_key ] = $final;
			}
		}
		$zip->close();

		if ( empty( $index ) ) {
			return new WP_Error( 'abmu_zip_no_images', __( 'The ZIP contains no supported images (jpg, jpeg, png, gif, webp).', 'bulk-media-uploader-anupress' ) );
		}

		return array(
			'dir'     => $dir,
			'index'   => $index,
			'count'   => count( $index ),
			'skipped' => $skipped,
		);
	}

	public static function safe_name( $name ) {
		$name = sanitize_file_name( $name );
		if ( $name === '' ) $name = 'file';
		return $name;
	}

	public static function unique_path( $path ) {
		if ( ! file_exists( $path ) ) return $path;
		$info  = pathinfo( $path );
		$base  = $info['filename'];
		$ext   = isset( $info['extension'] ) ? '.' . $info['extension'] : '';
		$dir   = $info['dirname'];
		for ( $i = 1; $i < 1000; $i++ ) {
			$try = trailingslashit( $dir ) . $base . '-' . $i . $ext;
			if ( ! file_exists( $try ) ) return $try;
		}
		return trailingslashit( $dir ) . $base . '-' . uniqid() . $ext;
	}

	/**
	 * Delete the per-job temp dir.
	 */
	public static function cleanup( $job_id ) {
		$dir = self::job_dir( $job_id );
		if ( ! is_dir( $dir ) ) return;
		self::rrmdir( $dir );
	}

	private static function rrmdir( $dir ) {
		if ( ! is_dir( $dir ) ) return;
		$items = @scandir( $dir );
		if ( ! is_array( $items ) ) return;
		foreach ( $items as $item ) {
			if ( $item === '.' || $item === '..' ) continue;
			$p = $dir . DIRECTORY_SEPARATOR . $item;
			if ( is_dir( $p ) ) self::rrmdir( $p );
			else @unlink( $p );
		}
		@rmdir( $dir );
	}
}
