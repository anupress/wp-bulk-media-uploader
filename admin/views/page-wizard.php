<?php
if ( ! defined( 'ABSPATH' ) ) exit;
$allowlist = Anupress_BMU_Ajax::get_allowlist();
?>
<div class="wrap abmu">

	<header class="abmu__hero">
		<div class="abmu__hero-inner">
			<p class="abmu__eyebrow">Bulk Media Uploader</p>
			<h1 class="abmu__h1"><?php esc_html_e( 'Import 1,000+ images with a CSV', 'bulk-media-uploader-anupress' ); ?></h1>
			<p class="abmu__lede"><?php esc_html_e( 'ZIP up your images (or list URLs), map CSV columns to WordPress fields, and this plugin does the rest — title, alt text, caption, description, and optional post attachment for every image.', 'bulk-media-uploader-anupress' ); ?></p>
		</div>
	</header>

	<ol class="abmu__stepper" aria-label="<?php esc_attr_e( 'Wizard steps', 'bulk-media-uploader-anupress' ); ?>">
		<li data-step="1" class="is-active"><span>1</span><?php esc_html_e( 'Upload', 'bulk-media-uploader-anupress' ); ?></li>
		<li data-step="2"><span>2</span><?php esc_html_e( 'Map columns', 'bulk-media-uploader-anupress' ); ?></li>
		<li data-step="3"><span>3</span><?php esc_html_e( 'Options', 'bulk-media-uploader-anupress' ); ?></li>
		<li data-step="4"><span>4</span><?php esc_html_e( 'Run', 'bulk-media-uploader-anupress' ); ?></li>
		<li data-step="5"><span>5</span><?php esc_html_e( 'Report', 'bulk-media-uploader-anupress' ); ?></li>
	</ol>

	<div class="abmu__alert" data-role="alert" hidden></div>

	<!-- ── Step 1: Upload ─────────────────────────────────────────── -->
	<section class="abmu__card" data-panel="1">
		<h2 class="abmu__h2"><?php esc_html_e( 'Step 1 — Upload your files', 'bulk-media-uploader-anupress' ); ?></h2>
		<p class="abmu__hint">
			<?php esc_html_e( 'CSV is required. ZIP is optional if your CSV includes a "url" column instead of filenames.', 'bulk-media-uploader-anupress' ); ?>
			<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=abmu_template' ), 'abmu_template' ) ); ?>" data-role="template-link"><?php esc_html_e( 'Download the CSV template', 'bulk-media-uploader-anupress' ); ?></a>
		</p>

		<div class="abmu__drops">
			<label class="abmu__drop" data-drop="csv">
				<input type="file" accept=".csv,.tsv,.txt,text/csv" hidden data-input="csv">
				<span class="abmu__drop-icon" aria-hidden="true">
					<svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/><path d="M8 13h8M8 17h8M8 9h2"/></svg>
				</span>
				<strong data-role="csv-label"><?php esc_html_e( 'Drop CSV here or click to browse', 'bulk-media-uploader-anupress' ); ?></strong>
				<em class="abmu__drop-meta"><?php esc_html_e( 'CSV · TSV · TXT — with a header row', 'bulk-media-uploader-anupress' ); ?></em>
			</label>

			<label class="abmu__drop" data-drop="zip">
				<input type="file" accept=".zip,application/zip" hidden data-input="zip">
				<span class="abmu__drop-icon" aria-hidden="true">
					<svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M17 8l-5-5-5 5"/><path d="M12 3v12"/></svg>
				</span>
				<strong data-role="zip-label"><?php esc_html_e( 'Drop ZIP here or click to browse (optional)', 'bulk-media-uploader-anupress' ); ?></strong>
				<em class="abmu__drop-meta"><?php esc_html_e( 'JPG · PNG · GIF · WebP', 'bulk-media-uploader-anupress' ); ?></em>
			</label>
		</div>

		<div class="abmu__actions">
			<button type="button" class="abmu__btn abmu__btn--primary" data-action="upload" disabled><?php esc_html_e( 'Continue', 'bulk-media-uploader-anupress' ); ?></button>
		</div>
	</section>

	<!-- ── Step 2: Mapping ───────────────────────────────────────── -->
	<section class="abmu__card" data-panel="2" hidden>
		<h2 class="abmu__h2"><?php esc_html_e( 'Step 2 — Map CSV columns to WordPress fields', 'bulk-media-uploader-anupress' ); ?></h2>
		<p class="abmu__hint" data-role="mapping-summary"></p>

		<div class="abmu__map" data-role="mapping">
			<!-- rows built by JS -->
		</div>

		<details class="abmu__preview">
			<summary><?php esc_html_e( 'Preview first 3 rows', 'bulk-media-uploader-anupress' ); ?></summary>
			<div class="abmu__preview-wrap" data-role="preview"></div>
		</details>

		<div class="abmu__actions">
			<button type="button" class="abmu__btn abmu__btn--ghost" data-nav="back"><?php esc_html_e( 'Back', 'bulk-media-uploader-anupress' ); ?></button>
			<button type="button" class="abmu__btn abmu__btn--primary" data-nav="next"><?php esc_html_e( 'Continue', 'bulk-media-uploader-anupress' ); ?></button>
		</div>
	</section>

	<!-- ── Step 3: Options ───────────────────────────────────────── -->
	<section class="abmu__card" data-panel="3" hidden>
		<h2 class="abmu__h2"><?php esc_html_e( 'Step 3 — Import options', 'bulk-media-uploader-anupress' ); ?></h2>

		<div class="abmu__opts">
			<label class="abmu__opt">
				<input type="checkbox" data-opt="skip_dupes" checked>
				<span>
					<strong><?php esc_html_e( 'Skip duplicates by filename', 'bulk-media-uploader-anupress' ); ?></strong>
					<em><?php esc_html_e( 'If a file with the same name already exists in Media Library, skip it.', 'bulk-media-uploader-anupress' ); ?></em>
				</span>
			</label>
			<label class="abmu__opt">
				<input type="checkbox" data-opt="auto_alt" checked>
				<span>
					<strong><?php esc_html_e( 'Auto-generate alt text from filename/title', 'bulk-media-uploader-anupress' ); ?></strong>
					<em><?php esc_html_e( 'When the CSV\'s alt column is empty, use the title (or filename with dashes replaced by spaces).', 'bulk-media-uploader-anupress' ); ?></em>
				</span>
			</label>
			<label class="abmu__opt">
				<input type="checkbox" data-opt="slugify">
				<span>
					<strong><?php esc_html_e( 'Slugify uploaded filename from title', 'bulk-media-uploader-anupress' ); ?></strong>
					<em><?php esc_html_e( 'Rename the uploaded file to a URL-friendly slug of the title (e.g. "Beach Sunset.jpg" → "beach-sunset.jpg"). Good for image SEO.', 'bulk-media-uploader-anupress' ); ?></em>
				</span>
			</label>
			<div class="abmu__opt-inline">
				<strong><?php esc_html_e( 'When a post is matched, attach as:', 'bulk-media-uploader-anupress' ); ?></strong>
				<label><input type="radio" name="abmu-attach" data-opt="attach_default" value="attachment" checked> <?php esc_html_e( 'Attachment', 'bulk-media-uploader-anupress' ); ?></label>
				<label><input type="radio" name="abmu-attach" data-opt="attach_default" value="featured"> <?php esc_html_e( 'Featured image', 'bulk-media-uploader-anupress' ); ?></label>
				<em><?php esc_html_e( 'Per-row "attach_as" column overrides this default.', 'bulk-media-uploader-anupress' ); ?></em>
			</div>
		</div>

		<div class="abmu__allowlist" data-role="allowlist-panel" hidden>
			<h3 class="abmu__h3"><?php esc_html_e( 'URL allowlist', 'bulk-media-uploader-anupress' ); ?></h3>
			<p class="abmu__hint">
				<?php esc_html_e( 'Your CSV has a mapped "url" column. For safety, remote fetches only work for hosts you list here. Subdomains are allowed automatically (add "example.com" and "cdn.example.com" also matches).', 'bulk-media-uploader-anupress' ); ?>
			</p>
			<?php if ( current_user_can( 'manage_options' ) ) : ?>
				<textarea data-role="allowlist" rows="4" placeholder="example.com&#10;cdn.example.com"><?php echo esc_textarea( implode( "\n", $allowlist ) ); ?></textarea>
				<button type="button" class="abmu__btn abmu__btn--ghost abmu__btn--sm" data-action="save-allowlist"><?php esc_html_e( 'Save allowlist', 'bulk-media-uploader-anupress' ); ?></button>
				<span class="abmu__saved" data-role="allowlist-saved" hidden><?php esc_html_e( 'Saved.', 'bulk-media-uploader-anupress' ); ?></span>
			<?php else : ?>
				<p class="abmu__hint"><em><?php esc_html_e( 'Only administrators can edit the URL allowlist. Current list:', 'bulk-media-uploader-anupress' ); ?></em></p>
				<code><?php echo $allowlist ? esc_html( implode( ', ', $allowlist ) ) : esc_html__( '(empty)', 'bulk-media-uploader-anupress' ); ?></code>
			<?php endif; ?>
		</div>

		<div class="abmu__actions">
			<button type="button" class="abmu__btn abmu__btn--ghost" data-nav="back"><?php esc_html_e( 'Back', 'bulk-media-uploader-anupress' ); ?></button>
			<button type="button" class="abmu__btn abmu__btn--primary" data-action="start"><?php esc_html_e( 'Start import', 'bulk-media-uploader-anupress' ); ?></button>
		</div>
	</section>

	<!-- ── Step 4: Progress ──────────────────────────────────────── -->
	<section class="abmu__card" data-panel="4" hidden>
		<h2 class="abmu__h2"><?php esc_html_e( 'Step 4 — Importing…', 'bulk-media-uploader-anupress' ); ?></h2>
		<p class="abmu__hint"><?php esc_html_e( 'Please keep this tab open. Images are uploaded in small batches to avoid server timeouts.', 'bulk-media-uploader-anupress' ); ?></p>

		<div class="abmu__progress">
			<div class="abmu__progress-bar" data-role="progress-fill"><span data-role="progress-text">0%</span></div>
		</div>
		<div class="abmu__stats">
			<div><strong data-role="stat-done">0</strong><span><?php esc_html_e( 'Done', 'bulk-media-uploader-anupress' ); ?></span></div>
			<div><strong data-role="stat-total">0</strong><span><?php esc_html_e( 'Total', 'bulk-media-uploader-anupress' ); ?></span></div>
			<div><strong data-role="stat-ok">0</strong><span><?php esc_html_e( 'Imported', 'bulk-media-uploader-anupress' ); ?></span></div>
			<div><strong data-role="stat-skip">0</strong><span><?php esc_html_e( 'Skipped', 'bulk-media-uploader-anupress' ); ?></span></div>
			<div><strong data-role="stat-fail">0</strong><span><?php esc_html_e( 'Failed', 'bulk-media-uploader-anupress' ); ?></span></div>
		</div>

		<div class="abmu__log-wrap">
			<h3 class="abmu__h3"><?php esc_html_e( 'Live log', 'bulk-media-uploader-anupress' ); ?></h3>
			<div class="abmu__log" data-role="log" aria-live="polite"></div>
		</div>
	</section>

	<!-- ── Step 5: Report ────────────────────────────────────────── -->
	<section class="abmu__card" data-panel="5" hidden>
		<h2 class="abmu__h2"><?php esc_html_e( 'Step 5 — Report', 'bulk-media-uploader-anupress' ); ?></h2>
		<p class="abmu__hint" data-role="report-summary"></p>

		<div class="abmu__stats abmu__stats--final">
			<div class="is-ok"><strong data-role="final-ok">0</strong><span><?php esc_html_e( 'Imported', 'bulk-media-uploader-anupress' ); ?></span></div>
			<div class="is-skip"><strong data-role="final-skip">0</strong><span><?php esc_html_e( 'Skipped', 'bulk-media-uploader-anupress' ); ?></span></div>
			<div class="is-fail"><strong data-role="final-fail">0</strong><span><?php esc_html_e( 'Failed', 'bulk-media-uploader-anupress' ); ?></span></div>
		</div>

		<div class="abmu__report" data-role="report-table"></div>

		<div class="abmu__actions">
			<a href="#" class="abmu__btn abmu__btn--ghost" data-action="download-report" download><?php esc_html_e( 'Download full report (CSV)', 'bulk-media-uploader-anupress' ); ?></a>
			<a href="<?php echo esc_url( admin_url( 'upload.php' ) ); ?>" class="abmu__btn abmu__btn--ghost"><?php esc_html_e( 'Open Media Library', 'bulk-media-uploader-anupress' ); ?></a>
			<button type="button" class="abmu__btn abmu__btn--primary" data-action="reset"><?php esc_html_e( 'Start another import', 'bulk-media-uploader-anupress' ); ?></button>
		</div>
	</section>

	<!-- ── Footer credit (dofollow) ──────────────────────────────── -->
	<footer class="abmu__foot">
		<p>
			<?php
			printf(
				/* translators: 1: plugin name link, 2: tools hub link, 3: image tools link */
				wp_kses(
					__( '%1$s · Free, open-source, and made by the team at %2$s. Also try our %3$s and other free WordPress helpers.', 'bulk-media-uploader-anupress' ),
					array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) )
				),
				'<a href="https://anupress.com/tools/bulk-media-upload/" target="_blank" rel="noopener"><strong>Bulk Media Uploader</strong></a>',
				'<a href="https://anupress.com/tools/" target="_blank" rel="noopener">Anupress Tools</a>',
				'<a href="https://anupress.com/tools/webp-converter/" target="_blank" rel="noopener">WebP Converter</a>'
			);
			?>
		</p>
	</footer>
</div>
