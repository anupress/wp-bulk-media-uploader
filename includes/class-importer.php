<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Imports a single CSV row as a WordPress attachment.
 * All the actual work happens per row so the caller (AJAX handler)
 * can loop N rows per chunk without holding the full job in memory.
 */
class Anupress_BMU_Importer {

	const ALLOWED_MIME = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'gif'          => 'image/gif',
		'webp'         => 'image/webp',
	);

	const MAX_URL_BYTES = 31457280; // 30 MB per remote file.

	/**
	 * Import one CSV row.
	 * @param array $row       CSV row keyed by header.
	 * @param array $mapping   [ wp_field => csv_header ]. wp_field ∈ filename,title,alt,caption,description,url,post_id,post_slug,attach_as
	 * @param array $options   [ skip_dupes, auto_alt, slugify, allowlist(array), attach_default ]
	 * @param array $zip_index [ basename => abs_path ] or null
	 * @return array { success:bool, attachment_id?:int, filename:string, skipped?:bool, error?:string, post_id?:int }
	 */
	public static function import_row( $row, $mapping, $options, $zip_index = null ) {
		$get = function( $key ) use ( $row, $mapping ) {
			if ( empty( $mapping[ $key ] ) ) return '';
			$header = $mapping[ $key ];
			return isset( $row[ $header ] ) ? trim( (string) $row[ $header ] ) : '';
		};

		$filename    = $get( 'filename' );
		$title       = $get( 'title' );
		$alt         = $get( 'alt' );
		$caption     = $get( 'caption' );
		$description = $get( 'description' );
		$url         = $get( 'url' );
		$post_id_raw = $get( 'post_id' );
		$post_slug   = $get( 'post_slug' );
		$attach_as   = $get( 'attach_as' );

		$post_id = intval( $post_id_raw );

		if ( ! empty( $options['skip_dupes'] ) && $filename !== '' && self::attachment_exists_by_filename( $filename ) ) {
			return array(
				'success'  => true,
				'skipped'  => true,
				'filename' => $filename,
				'error'    => __( 'Skipped: filename already exists in Media Library.', 'bulk-media-uploader-anupress' ),
			);
		}

		// Locate source file: ZIP first, then URL.
		$src = null;
		if ( $filename !== '' && is_array( $zip_index ) && isset( $zip_index[ $filename ] ) ) {
			$src = array( 'kind' => 'zip', 'path' => $zip_index[ $filename ] );
		} elseif ( $url !== '' ) {
			$src = self::fetch_url( $url, isset( $options['allowlist'] ) ? $options['allowlist'] : array() );
			if ( is_wp_error( $src ) ) {
				return array(
					'success'  => false,
					'filename' => $filename ?: $url,
					'error'    => $src->get_error_message(),
				);
			}
		} else {
			return array(
				'success'  => false,
				'filename' => $filename ?: '(no source)',
				'error'    => __( 'Row has neither a matching ZIP file nor a URL.', 'bulk-media-uploader-anupress' ),
			);
		}

		// Determine final filename (slugify from title if enabled).
		$final_name = $filename !== '' ? $filename : basename( $src['path'] );
		if ( ! empty( $options['slugify'] ) && $title !== '' ) {
			$ext        = strtolower( pathinfo( $final_name, PATHINFO_EXTENSION ) );
			$slug       = sanitize_title( $title );
			if ( $slug !== '' && $ext !== '' ) {
				$final_name = $slug . '.' . $ext;
			}
		}
		$final_name = sanitize_file_name( $final_name );

		// Sideload into uploads.
		$attach_id = self::sideload( $src['path'], $final_name, $post_id );
		if ( is_wp_error( $attach_id ) ) {
			return array(
				'success'  => false,
				'filename' => $final_name,
				'error'    => $attach_id->get_error_message(),
			);
		}

		// Metadata.
		if ( $title !== '' ) {
			wp_update_post( array( 'ID' => $attach_id, 'post_title' => $title ) );
		}
		if ( $caption !== '' ) {
			wp_update_post( array( 'ID' => $attach_id, 'post_excerpt' => $caption ) );
		}
		if ( $description !== '' ) {
			wp_update_post( array( 'ID' => $attach_id, 'post_content' => $description ) );
		}
		if ( $alt === '' && ! empty( $options['auto_alt'] ) ) {
			$alt = self::auto_alt( $title !== '' ? $title : $final_name );
		}
		if ( $alt !== '' ) {
			update_post_meta( $attach_id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
		}

		// Attach to post (by post_id, or by slug lookup).
		$resolved_post = 0;
		if ( $post_id > 0 && get_post( $post_id ) ) {
			$resolved_post = $post_id;
		} elseif ( $post_slug !== '' ) {
			$resolved_post = self::find_post_by_slug( $post_slug );
		}

		if ( $resolved_post > 0 ) {
			$mode = $attach_as !== '' ? strtolower( $attach_as ) : ( ! empty( $options['attach_default'] ) ? $options['attach_default'] : 'attachment' );
			if ( $mode === 'featured' ) {
				set_post_thumbnail( $resolved_post, $attach_id );
				wp_update_post( array( 'ID' => $attach_id, 'post_parent' => $resolved_post ) );
			} else {
				wp_update_post( array( 'ID' => $attach_id, 'post_parent' => $resolved_post ) );
			}
		}

		return array(
			'success'       => true,
			'attachment_id' => $attach_id,
			'filename'      => $final_name,
			'post_id'       => $resolved_post,
		);
	}

	/**
	 * Fetch a remote URL to a temp file, honouring the allowlist and safe_remote_get (no internal IPs).
	 */
	private static function fetch_url( $url, $allowlist ) {
		if ( ! wp_http_validate_url( $url ) ) {
			return new WP_Error( 'abmu_url_invalid', __( 'URL is invalid.', 'bulk-media-uploader-anupress' ) );
		}
		$parts = wp_parse_url( $url );
		if ( empty( $parts['scheme'] ) || strtolower( $parts['scheme'] ) !== 'https' ) {
			return new WP_Error( 'abmu_url_not_https', __( 'Only https:// URLs are allowed.', 'bulk-media-uploader-anupress' ) );
		}
		$host = strtolower( isset( $parts['host'] ) ? $parts['host'] : '' );
		if ( $host === '' ) {
			return new WP_Error( 'abmu_url_no_host', __( 'URL has no host.', 'bulk-media-uploader-anupress' ) );
		}
		if ( ! self::host_allowed( $host, $allowlist ) ) {
			return new WP_Error( 'abmu_url_not_allowed', sprintf( __( 'Host "%s" is not on the URL allowlist. Add it under Options.', 'bulk-media-uploader-anupress' ), $host ) );
		}

		$tmp = wp_tempnam( basename( wp_parse_url( $url, PHP_URL_PATH ) ) );
		if ( ! $tmp ) {
			return new WP_Error( 'abmu_tmp_fail', __( 'Could not create temporary file for URL fetch.', 'bulk-media-uploader-anupress' ) );
		}

		$response = wp_safe_remote_get( $url, array(
			'timeout'  => 30,
			'stream'   => true,
			'filename' => $tmp,
			'headers'  => array( 'Accept' => 'image/*' ),
		) );

		if ( is_wp_error( $response ) ) {
			@unlink( $tmp );
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			@unlink( $tmp );
			return new WP_Error( 'abmu_url_http', sprintf( __( 'URL fetch failed with HTTP %d.', 'bulk-media-uploader-anupress' ), $code ) );
		}
		if ( filesize( $tmp ) > self::MAX_URL_BYTES ) {
			@unlink( $tmp );
			return new WP_Error( 'abmu_url_too_big', __( 'Remote file exceeds 30 MB limit.', 'bulk-media-uploader-anupress' ) );
		}
		$ctype = strtolower( wp_remote_retrieve_header( $response, 'content-type' ) );
		if ( $ctype && strpos( $ctype, 'image/' ) !== 0 ) {
			@unlink( $tmp );
			return new WP_Error( 'abmu_url_bad_type', sprintf( __( 'Remote file is not an image (Content-Type: %s).', 'bulk-media-uploader-anupress' ), $ctype ) );
		}

		return array( 'kind' => 'url', 'path' => $tmp );
	}

	private static function host_allowed( $host, $allowlist ) {
		if ( empty( $allowlist ) || ! is_array( $allowlist ) ) return false;
		$host = strtolower( $host );
		foreach ( $allowlist as $entry ) {
			$entry = strtolower( trim( (string) $entry ) );
			if ( $entry === '' ) continue;
			if ( $host === $entry ) return true;
			// Allow subdomains: entry "example.com" also matches "cdn.example.com".
			if ( substr( $host, -1 * ( strlen( $entry ) + 1 ) ) === '.' . $entry ) return true;
		}
		return false;
	}

	private static function sideload( $src_path, $desired_name, $post_id = 0 ) {
		if ( ! function_exists( 'wp_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		if ( ! file_exists( $src_path ) ) {
			return new WP_Error( 'abmu_src_missing', __( 'Source file no longer exists.', 'bulk-media-uploader-anupress' ) );
		}

		// wp_handle_sideload moves the file — so give it a copy, keeping the original around
		// (ZIP-extracted files must survive across multiple rows; URL temps are one-shot).
		$copy = wp_tempnam( $desired_name );
		if ( ! $copy ) return new WP_Error( 'abmu_tmp_fail', __( 'Could not create temporary copy.', 'bulk-media-uploader-anupress' ) );
		if ( ! @copy( $src_path, $copy ) ) {
			@unlink( $copy );
			return new WP_Error( 'abmu_copy_fail', __( 'Could not copy source file.', 'bulk-media-uploader-anupress' ) );
		}

		$file_array = array(
			'name'     => $desired_name,
			'tmp_name' => $copy,
			'error'    => 0,
			'size'     => filesize( $copy ),
		);

		$overrides = array(
			'test_form' => false,
			'mimes'     => self::ALLOWED_MIME,
		);

		$sideloaded = wp_handle_sideload( $file_array, $overrides );
		if ( isset( $sideloaded['error'] ) ) {
			@unlink( $copy );
			return new WP_Error( 'abmu_sideload_fail', $sideloaded['error'] );
		}

		$attachment = array(
			'post_mime_type' => $sideloaded['type'],
			'post_title'     => preg_replace( '/\.[^.]+$/', '', $desired_name ),
			'post_content'   => '',
			'post_status'    => 'inherit',
			'post_parent'    => $post_id,
		);
		$attach_id  = wp_insert_attachment( $attachment, $sideloaded['file'], $post_id );
		if ( is_wp_error( $attach_id ) ) {
			return $attach_id;
		}
		$meta = wp_generate_attachment_metadata( $attach_id, $sideloaded['file'] );
		wp_update_attachment_metadata( $attach_id, $meta );

		return $attach_id;
	}

	private static function attachment_exists_by_filename( $filename ) {
		$filename = basename( $filename );
		if ( $filename === '' ) return false;
		global $wpdb;
		$like = '%/' . $wpdb->esc_like( $filename );
		$like2 = $wpdb->esc_like( $filename );
		$id = $wpdb->get_var( $wpdb->prepare(
			"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND ( meta_value LIKE %s OR meta_value = %s ) LIMIT 1",
			$like, $like2
		) );
		return ! empty( $id );
	}

	private static function find_post_by_slug( $slug ) {
		$slug = sanitize_title( $slug );
		if ( $slug === '' ) return 0;
		$types = get_post_types( array( 'public' => true ) );
		foreach ( array( 'post', 'page' ) as $priority ) {
			if ( isset( $types[ $priority ] ) ) {
				$p = get_page_by_path( $slug, OBJECT, $priority );
				if ( $p ) return (int) $p->ID;
			}
		}
		foreach ( $types as $t ) {
			$p = get_page_by_path( $slug, OBJECT, $t );
			if ( $p ) return (int) $p->ID;
		}
		return 0;
	}

	public static function auto_alt( $source ) {
		$source = preg_replace( '/\.[^.]+$/', '', $source );
		$source = str_replace( array( '-', '_' ), ' ', $source );
		$source = preg_replace( '/\s+/', ' ', $source );
		$source = trim( $source );
		return $source === '' ? '' : ucfirst( $source );
	}
}
