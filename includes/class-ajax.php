<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * AJAX endpoints for the wizard.
 * All endpoints require the `upload_files` capability and a valid nonce.
 * Job state lives in wp_options as `abmu_job_{job_id}` and is auto-cleaned
 * after 24 hours by the daily cron.
 */
class Anupress_BMU_Ajax {

	const NONCE_ACTION = 'abmu_admin';
	const CHUNK_SIZE   = 20;
	const JOB_TTL      = 86400; // 24h

	private static $instance = null;
	public static function instance() {
		if ( ! self::$instance ) self::$instance = new self();
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_ajax_abmu_upload',           array( $this, 'ajax_upload' ) );
		add_action( 'wp_ajax_abmu_start',            array( $this, 'ajax_start' ) );
		add_action( 'wp_ajax_abmu_chunk',            array( $this, 'ajax_chunk' ) );
		add_action( 'wp_ajax_abmu_finalize',         array( $this, 'ajax_finalize' ) );
		add_action( 'wp_ajax_abmu_save_allowlist',   array( $this, 'ajax_save_allowlist' ) );
		add_action( 'admin_post_abmu_template',      array( $this, 'download_template' ) );
		add_action( 'admin_post_abmu_report',        array( $this, 'download_report' ) );
	}

	// --- helpers ------------------------------------------------------------

	private function guard() {
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to upload files.', 'bulk-media-uploader-anupress' ) ), 403 );
		}
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
	}

	public static function get_allowlist() {
		$raw = get_option( 'abmu_url_allowlist', '' );
		if ( ! is_string( $raw ) ) $raw = '';
		$parts = preg_split( '/[\s,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY );
		return array_values( array_unique( array_map( 'strtolower', array_map( 'trim', $parts ) ) ) );
	}

	private static function job_key( $id ) {
		$id = preg_replace( '/[^a-z0-9_-]/i', '', $id );
		return ABMU_JOB_PREFIX . $id;
	}

	private static function load_job( $id ) {
		if ( $id === '' ) return null;
		$job = get_option( self::job_key( $id ), null );
		return is_array( $job ) ? $job : null;
	}

	private static function save_job( $id, $job ) {
		update_option( self::job_key( $id ), $job, false );
	}

	private static function delete_job( $id ) {
		delete_option( self::job_key( $id ) );
	}

	// --- endpoints ----------------------------------------------------------

	public function ajax_upload() {
		$this->guard();

		if ( empty( $_FILES['csv'] ) || ! isset( $_FILES['csv']['tmp_name'] ) || ! is_uploaded_file( $_FILES['csv']['tmp_name'] ) ) {
			wp_send_json_error( array( 'message' => __( 'CSV file is required.', 'bulk-media-uploader-anupress' ) ) );
		}
		$csv_ext = strtolower( pathinfo( $_FILES['csv']['name'], PATHINFO_EXTENSION ) );
		if ( ! in_array( $csv_ext, array( 'csv', 'tsv', 'txt' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'CSV file must have a .csv, .tsv, or .txt extension.', 'bulk-media-uploader-anupress' ) ) );
		}

		$parsed = Anupress_BMU_CSV_Parser::parse_file( $_FILES['csv']['tmp_name'] );
		if ( is_wp_error( $parsed ) ) {
			wp_send_json_error( array( 'message' => $parsed->get_error_message() ) );
		}
		if ( empty( $parsed['rows'] ) ) {
			wp_send_json_error( array( 'message' => __( 'CSV has headers but no data rows.', 'bulk-media-uploader-anupress' ) ) );
		}

		$job_id    = wp_generate_password( 12, false, false );
		$zip_info  = null;

		if ( ! empty( $_FILES['zip'] ) && isset( $_FILES['zip']['tmp_name'] ) && is_uploaded_file( $_FILES['zip']['tmp_name'] ) ) {
			$zip_ext = strtolower( pathinfo( $_FILES['zip']['name'], PATHINFO_EXTENSION ) );
			if ( $zip_ext !== 'zip' ) {
				wp_send_json_error( array( 'message' => __( 'Media archive must be a .zip file.', 'bulk-media-uploader-anupress' ) ) );
			}
			$zip_info = Anupress_BMU_Zip_Handler::extract( $_FILES['zip']['tmp_name'], $job_id );
			if ( is_wp_error( $zip_info ) ) {
				wp_send_json_error( array( 'message' => $zip_info->get_error_message() ) );
			}
		}

		$job = array(
			'created'    => time(),
			'status'     => 'pending',
			'headers'    => $parsed['headers'],
			'rows'       => $parsed['rows'],
			'total'      => count( $parsed['rows'] ),
			'cursor'     => 0,
			'mapping'    => array(),
			'options'    => array(),
			'zip_index'  => $zip_info ? $zip_info['index'] : null,
			'zip_count'  => $zip_info ? $zip_info['count'] : 0,
			'results'    => array(),
			'summary'    => array( 'success' => 0, 'skipped' => 0, 'failed' => 0 ),
		);
		self::save_job( $job_id, $job );

		wp_send_json_success( array(
			'job_id'         => $job_id,
			'headers'        => $parsed['headers'],
			'row_count'      => $job['total'],
			'zip_count'      => $job['zip_count'],
			'auto_mapping'   => self::auto_map( $parsed['headers'] ),
			'allowlist'      => self::get_allowlist(),
			'preview'        => array_slice( $parsed['rows'], 0, 3 ),
		) );
	}

	public function ajax_start() {
		$this->guard();
		$job_id = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
		$job    = self::load_job( $job_id );
		if ( ! $job ) wp_send_json_error( array( 'message' => __( 'Job not found or expired.', 'bulk-media-uploader-anupress' ) ) );

		$mapping_raw = isset( $_POST['mapping'] ) ? (array) wp_unslash( $_POST['mapping'] ) : array();
		$options_raw = isset( $_POST['options'] ) ? (array) wp_unslash( $_POST['options'] ) : array();

		$mapping = array();
		$fields  = array( 'filename', 'title', 'alt', 'caption', 'description', 'url', 'post_id', 'post_slug', 'attach_as' );
		foreach ( $fields as $f ) {
			$val = isset( $mapping_raw[ $f ] ) ? sanitize_text_field( $mapping_raw[ $f ] ) : '';
			if ( $val !== '' && in_array( $val, $job['headers'], true ) ) {
				$mapping[ $f ] = $val;
			}
		}
		if ( empty( $mapping['filename'] ) && empty( $mapping['url'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Map either "filename" (for ZIP) or "url" (for remote fetch) — one is required.', 'bulk-media-uploader-anupress' ) ) );
		}

		$options = array(
			'skip_dupes'     => ! empty( $options_raw['skip_dupes'] ),
			'auto_alt'       => ! empty( $options_raw['auto_alt'] ),
			'slugify'        => ! empty( $options_raw['slugify'] ),
			'attach_default' => ( isset( $options_raw['attach_default'] ) && $options_raw['attach_default'] === 'featured' ) ? 'featured' : 'attachment',
			'allowlist'      => self::get_allowlist(),
		);

		$job['mapping'] = $mapping;
		$job['options'] = $options;
		$job['status']  = 'running';
		$job['cursor']  = 0;
		$job['results'] = array();
		$job['summary'] = array( 'success' => 0, 'skipped' => 0, 'failed' => 0 );
		self::save_job( $job_id, $job );

		wp_send_json_success( array(
			'job_id'     => $job_id,
			'total'      => $job['total'],
			'chunk_size' => self::CHUNK_SIZE,
		) );
	}

	public function ajax_chunk() {
		$this->guard();
		@set_time_limit( 90 );

		$job_id = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
		$job    = self::load_job( $job_id );
		if ( ! $job ) wp_send_json_error( array( 'message' => __( 'Job not found or expired.', 'bulk-media-uploader-anupress' ) ) );
		if ( $job['status'] !== 'running' ) {
			wp_send_json_error( array( 'message' => __( 'Job is not in a running state.', 'bulk-media-uploader-anupress' ) ) );
		}

		$start = intval( $job['cursor'] );
		$end   = min( $job['total'], $start + self::CHUNK_SIZE );
		$batch = array_slice( $job['rows'], $start, $end - $start );
		$log   = array();

		foreach ( $batch as $idx => $row ) {
			$row_num = $start + $idx + 1;
			$res = Anupress_BMU_Importer::import_row( $row, $job['mapping'], $job['options'], $job['zip_index'] );
			$res['row'] = $row_num;
			$job['results'][] = $res;
			if ( ! empty( $res['success'] ) && ! empty( $res['skipped'] ) ) {
				$job['summary']['skipped']++;
			} elseif ( ! empty( $res['success'] ) ) {
				$job['summary']['success']++;
			} else {
				$job['summary']['failed']++;
			}
			$log[] = array(
				'row'      => $row_num,
				'filename' => isset( $res['filename'] ) ? $res['filename'] : '',
				'status'   => ! empty( $res['success'] ) ? ( ! empty( $res['skipped'] ) ? 'skipped' : 'ok' ) : 'failed',
				'error'    => isset( $res['error'] ) ? $res['error'] : '',
				'attach'   => isset( $res['attachment_id'] ) ? intval( $res['attachment_id'] ) : 0,
			);
		}

		$job['cursor'] = $end;
		if ( $end >= $job['total'] ) {
			$job['status'] = 'complete';
		}
		self::save_job( $job_id, $job );

		wp_send_json_success( array(
			'done'    => $end,
			'total'   => $job['total'],
			'summary' => $job['summary'],
			'log'     => $log,
			'status'  => $job['status'],
		) );
	}

	public function ajax_finalize() {
		$this->guard();
		$job_id = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
		$job    = self::load_job( $job_id );
		if ( ! $job ) wp_send_json_error( array( 'message' => __( 'Job not found or expired.', 'bulk-media-uploader-anupress' ) ) );

		Anupress_BMU_Zip_Handler::cleanup( $job_id );
		$summary = $job['summary'];
		// Keep the job row for the report download; the daily cron will prune it.
		wp_send_json_success( array( 'summary' => $summary ) );
	}

	public function ajax_save_allowlist() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission.', 'bulk-media-uploader-anupress' ) ), 403 );
		}
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		$raw   = isset( $_POST['allowlist'] ) ? wp_unslash( $_POST['allowlist'] ) : '';
		$parts = preg_split( '/[\s,]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY );
		$clean = array();
		foreach ( $parts as $p ) {
			$p = strtolower( trim( $p ) );
			// Strip scheme/path if pasted as URL.
			if ( strpos( $p, '://' ) !== false ) {
				$host = wp_parse_url( $p, PHP_URL_HOST );
				if ( $host ) $p = strtolower( $host );
			}
			$p = preg_replace( '/^www\./', '', $p );
			$p = preg_replace( '/[^a-z0-9\.\-]/', '', $p );
			if ( $p !== '' && strpos( $p, '.' ) !== false ) {
				$clean[] = $p;
			}
		}
		$clean = array_values( array_unique( $clean ) );
		update_option( 'abmu_url_allowlist', implode( "\n", $clean ) );
		wp_send_json_success( array( 'allowlist' => $clean ) );
	}

	public function download_template() {
		if ( ! current_user_can( 'upload_files' ) ) wp_die( 'Forbidden', 403 );
		check_admin_referer( 'abmu_template' );

		$path = ABMU_DIR . 'assets/template.csv';
		if ( ! is_readable( $path ) ) wp_die( 'Template not found.', 404 );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="bulk-media-template.csv"' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path );
		exit;
	}

	public function download_report() {
		if ( ! current_user_can( 'upload_files' ) ) wp_die( 'Forbidden', 403 );
		check_admin_referer( 'abmu_report' );

		$job_id = isset( $_GET['job_id'] ) ? sanitize_text_field( wp_unslash( $_GET['job_id'] ) ) : '';
		$job    = self::load_job( $job_id );
		if ( ! $job ) wp_die( 'Job not found.', 404 );

		$headers = array( 'row', 'filename', 'status', 'attachment_id', 'error' );
		$rows    = array();
		foreach ( $job['results'] as $r ) {
			$status = ! empty( $r['success'] ) ? ( ! empty( $r['skipped'] ) ? 'skipped' : 'ok' ) : 'failed';
			$rows[] = array(
				'row'           => isset( $r['row'] ) ? $r['row'] : '',
				'filename'      => isset( $r['filename'] ) ? $r['filename'] : '',
				'status'        => $status,
				'attachment_id' => isset( $r['attachment_id'] ) ? $r['attachment_id'] : '',
				'error'         => isset( $r['error'] ) ? $r['error'] : '',
			);
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="bulk-media-report-' . $job_id . '.csv"' );
		echo Anupress_BMU_CSV_Parser::rows_to_csv( $headers, $rows );
		exit;
	}

	// --- misc ---------------------------------------------------------------

	public static function auto_map( array $headers ) {
		$candidates = array(
			'filename'    => array( 'filename', 'file_name', 'file', 'image', 'image_name', 'name' ),
			'title'       => array( 'title', 'image_title', 'post_title' ),
			'alt'         => array( 'alt', 'alt_text', 'alttext', 'image_alt' ),
			'caption'     => array( 'caption', 'image_caption' ),
			'description' => array( 'description', 'desc', 'image_description', 'content' ),
			'url'         => array( 'url', 'image_url', 'src', 'source' ),
			'post_id'     => array( 'post_id', 'post', 'postid' ),
			'post_slug'   => array( 'post_slug', 'slug', 'permalink' ),
			'attach_as'   => array( 'attach_as', 'attachment_type', 'as' ),
		);
		$lower = array();
		foreach ( $headers as $h ) $lower[ strtolower( trim( $h ) ) ] = $h;
		$map = array();
		foreach ( $candidates as $field => $names ) {
			foreach ( $names as $n ) {
				if ( isset( $lower[ $n ] ) ) { $map[ $field ] = $lower[ $n ]; break; }
			}
		}
		return $map;
	}

	public static function cleanup_stale_jobs() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
			$wpdb->esc_like( ABMU_JOB_PREFIX ) . '%'
		) );
		if ( ! $rows ) return;
		$cutoff = time() - self::JOB_TTL;
		foreach ( $rows as $r ) {
			$job = get_option( $r->option_name, null );
			if ( ! is_array( $job ) || empty( $job['created'] ) || $job['created'] < $cutoff ) {
				$id = str_replace( ABMU_JOB_PREFIX, '', $r->option_name );
				Anupress_BMU_Zip_Handler::cleanup( $id );
				delete_option( $r->option_name );
			}
		}
	}
}
