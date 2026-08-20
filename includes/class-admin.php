<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Registers the admin menu, enqueues assets on the plugin's page only,
 * and renders the wizard view.
 */
class Anupress_BMU_Admin {

	const MENU_SLUG = 'abmu-uploader';

	private static $instance = null;
	public static function instance() {
		if ( ! self::$instance ) self::$instance = new self();
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu',            array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ABMU_FILE ), array( $this, 'action_links' ) );
	}

	public function register_menu() {
		add_menu_page(
			__( 'Bulk Media Uploader', 'bulk-media-uploader-anupress' ),
			__( 'Bulk Uploader', 'bulk-media-uploader-anupress' ),
			'upload_files',
			self::MENU_SLUG,
			array( $this, 'render_page' ),
			'dashicons-images-alt2',
			30
		);
	}

	public function enqueue_assets( $hook ) {
		if ( strpos( $hook, self::MENU_SLUG ) === false ) return;

		wp_enqueue_style(
			'abmu-admin',
			ABMU_URL . 'admin/css/admin.css',
			array(),
			ABMU_VERSION
		);
		wp_enqueue_script(
			'abmu-admin',
			ABMU_URL . 'admin/js/admin.js',
			array(),
			ABMU_VERSION,
			true
		);
		wp_localize_script( 'abmu-admin', 'ABMU', array(
			'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
			'nonce'          => wp_create_nonce( Anupress_BMU_Ajax::NONCE_ACTION ),
			'templateUrl'    => wp_nonce_url( admin_url( 'admin-post.php?action=abmu_template' ), 'abmu_template' ),
			'reportUrlBase'  => wp_nonce_url( admin_url( 'admin-post.php?action=abmu_report' ), 'abmu_report' ),
			'canManage'      => current_user_can( 'manage_options' ),
			'allowlist'      => Anupress_BMU_Ajax::get_allowlist(),
			'siteUrl'        => home_url(),
			'i18n'           => array(
				'dropCsv'      => __( 'Drop CSV here or click to browse', 'bulk-media-uploader-anupress' ),
				'dropZip'      => __( 'Drop ZIP here or click to browse (optional)', 'bulk-media-uploader-anupress' ),
				'processing'   => __( 'Processing…', 'bulk-media-uploader-anupress' ),
				'oneRow'       => __( '%d row', 'bulk-media-uploader-anupress' ),
				'nRows'        => __( '%d rows', 'bulk-media-uploader-anupress' ),
				'oneImage'     => __( '%d image', 'bulk-media-uploader-anupress' ),
				'nImages'      => __( '%d images', 'bulk-media-uploader-anupress' ),
				'confirmClose' => __( 'An import is in progress. Leave anyway?', 'bulk-media-uploader-anupress' ),
			),
		) );
	}

	public function action_links( $links ) {
		$url = admin_url( 'admin.php?page=' . self::MENU_SLUG );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Upload', 'bulk-media-uploader-anupress' ) . '</a>' );
		return $links;
	}

	public function render_page() {
		if ( ! current_user_can( 'upload_files' ) ) wp_die( 'Forbidden' );
		include ABMU_DIR . 'admin/views/page-wizard.php';
	}
}
