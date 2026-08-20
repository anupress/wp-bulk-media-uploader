/* Bulk Media Uploader by Anupress — wizard controller.
   Vanilla JS, no dependencies. Handles: drop zones, upload,
   column mapping, options, chunked processing loop, report. */

(function () {
	'use strict';
	if (typeof window.ABMU === 'undefined') return;

	var root = document.querySelector('.abmu');
	if (!root) return;

	// ── State ──────────────────────────────────────────────
	var state = {
		step: 1,
		csvFile: null,
		zipFile: null,
		jobId: null,
		headers: [],
		autoMap: {},
		rowCount: 0,
		zipCount: 0,
		preview: [],
		mapping: {},
		options: {
			skip_dupes: true,
			auto_alt: true,
			slugify: false,
			attach_default: 'attachment'
		},
		progress: { done: 0, total: 0, ok: 0, skipped: 0, failed: 0 },
		running: false
	};

	var $ = function (sel, ctx) { return (ctx || document).querySelector(sel); };
	var $$ = function (sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); };

	var alertBox = $('[data-role="alert"]', root);

	// ── Helpers ────────────────────────────────────────────
	function showAlert(message, tone) {
		alertBox.className = 'abmu__alert' + (tone ? ' is-' + tone : '');
		alertBox.textContent = message;
		alertBox.hidden = false;
		if (tone === 'ok' || tone === 'info') {
			setTimeout(function () { alertBox.hidden = true; }, 4000);
		}
	}
	function clearAlert() { alertBox.hidden = true; }

	function setStep(step) {
		state.step = step;
		$$('[data-panel]', root).forEach(function (p) {
			p.hidden = parseInt(p.getAttribute('data-panel'), 10) !== step;
		});
		$$('.abmu__stepper li').forEach(function (li) {
			var n = parseInt(li.getAttribute('data-step'), 10);
			li.classList.remove('is-active', 'is-done');
			if (n === step) li.classList.add('is-active');
			else if (n < step) li.classList.add('is-done');
		});
		window.scrollTo({ top: 0, behavior: 'smooth' });
	}

	function fmt(count, one, many) {
		return (count === 1 ? one : many).replace('%d', count);
	}

	function humanizeField(k) {
		return k.replace(/_/g, ' ').replace(/^./, function (c) { return c.toUpperCase(); });
	}

	// ── Warn on close during import ────────────────────────
	window.addEventListener('beforeunload', function (e) {
		if (state.running) {
			e.preventDefault();
			e.returnValue = ABMU.i18n.confirmClose;
			return ABMU.i18n.confirmClose;
		}
	});

	// ── Drop zones ─────────────────────────────────────────
	function bindDrop(kind) {
		var drop = $('[data-drop="' + kind + '"]', root);
		var input = $('[data-input="' + kind + '"]', drop);
		var label = $('[data-role="' + kind + '-label"]', drop);

		function handleFile(f) {
			if (!f) return;
			state[kind + 'File'] = f;
			drop.classList.add('is-filled');
			label.textContent = f.name + '  (' + prettyBytes(f.size) + ')';
			updateContinue();
		}

		input.addEventListener('change', function (e) { handleFile(e.target.files[0]); });
		['dragenter', 'dragover'].forEach(function (ev) {
			drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('is-hover'); });
		});
		['dragleave', 'drop'].forEach(function (ev) {
			drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('is-hover'); });
		});
		drop.addEventListener('drop', function (e) {
			var f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
			if (f) handleFile(f);
		});
	}
	bindDrop('csv');
	bindDrop('zip');

	function updateContinue() {
		$('[data-action="upload"]', root).disabled = !state.csvFile;
	}

	function prettyBytes(n) {
		if (n < 1024) return n + ' B';
		if (n < 1024 * 1024) return (n / 1024).toFixed(1) + ' KB';
		if (n < 1024 * 1024 * 1024) return (n / (1024 * 1024)).toFixed(1) + ' MB';
		return (n / (1024 * 1024 * 1024)).toFixed(2) + ' GB';
	}

	// ── Step 1 → 2: upload ─────────────────────────────────
	$('[data-action="upload"]', root).addEventListener('click', function () {
		if (!state.csvFile) return;
		clearAlert();
		var btn = this;
		btn.disabled = true; btn.textContent = ABMU.i18n.processing;

		var fd = new FormData();
		fd.append('action', 'abmu_upload');
		fd.append('nonce', ABMU.nonce);
		fd.append('csv', state.csvFile);
		if (state.zipFile) fd.append('zip', state.zipFile);

		fetch(ABMU.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (res) {
				btn.disabled = false; btn.textContent = 'Continue';
				if (!res || !res.success) {
					showAlert((res && res.data && res.data.message) || 'Upload failed.', 'warn');
					return;
				}
				var d = res.data;
				state.jobId = d.job_id;
				state.headers = d.headers;
				state.autoMap = d.auto_mapping;
				state.rowCount = d.row_count;
				state.zipCount = d.zip_count;
				state.preview = d.preview;
				state.mapping = Object.assign({}, d.auto_mapping);
				renderMapping();
				renderPreview();
				updateMappingSummary();
				setStep(2);
			})
			.catch(function (err) {
				btn.disabled = false; btn.textContent = 'Continue';
				showAlert('Network error: ' + err.message, 'warn');
			});
	});

	// ── Step 2: mapping ────────────────────────────────────
	var FIELDS = [
		{ key: 'filename',    label: 'Filename',      hint: 'Matches a file inside the ZIP', required: 'zip' },
		{ key: 'url',         label: 'URL',           hint: 'Full https:// URL — allowlist required', required: 'nozip' },
		{ key: 'title',       label: 'Title',         hint: 'Media Library title (shown to editors)' },
		{ key: 'alt',         label: 'Alt text',      hint: 'Screen-reader / image-SEO alt text' },
		{ key: 'caption',     label: 'Caption',       hint: 'Optional caption text' },
		{ key: 'description', label: 'Description',   hint: 'Long description' },
		{ key: 'post_id',     label: 'Post ID',       hint: 'Numeric post/page ID to attach to' },
		{ key: 'post_slug',   label: 'Post slug',     hint: 'Post/page slug to attach to (looked up)' },
		{ key: 'attach_as',   label: 'Attach as',     hint: '"featured" or "attachment" — overrides default' }
	];

	function renderMapping() {
		var wrap = $('[data-role="mapping"]', root);
		wrap.innerHTML = '';
		var hasZip = state.zipCount > 0;
		FIELDS.forEach(function (f) {
			var row = document.createElement('div');
			row.className = 'abmu__map-row';
			if ((f.required === 'zip' && hasZip) || (f.required === 'nozip' && !hasZip)) {
				row.classList.add('is-required');
			}
			var col1 = document.createElement('div');
			col1.innerHTML = '<strong>' + f.label + '</strong><em>' + f.hint + '</em>';

			var col2 = document.createElement('div');
			var sel = document.createElement('select');
			sel.setAttribute('data-map', f.key);
			var optNone = document.createElement('option');
			optNone.value = ''; optNone.textContent = '— not mapped —';
			sel.appendChild(optNone);
			state.headers.forEach(function (h) {
				var o = document.createElement('option');
				o.value = h; o.textContent = h;
				if (state.mapping[f.key] === h) o.selected = true;
				sel.appendChild(o);
			});
			sel.addEventListener('change', function () {
				if (sel.value) state.mapping[f.key] = sel.value;
				else delete state.mapping[f.key];
				updateMappingSummary();
			});
			col2.appendChild(sel);

			row.appendChild(col1);
			row.appendChild(col2);
			wrap.appendChild(row);
		});
	}

	function renderPreview() {
		var wrap = $('[data-role="preview"]', root);
		if (!state.preview || !state.preview.length) { wrap.textContent = '(no preview available)'; return; }
		var t = document.createElement('table');
		var thead = document.createElement('thead');
		var tr = document.createElement('tr');
		state.headers.forEach(function (h) {
			var th = document.createElement('th'); th.textContent = h; tr.appendChild(th);
		});
		thead.appendChild(tr); t.appendChild(thead);
		var tbody = document.createElement('tbody');
		state.preview.forEach(function (row) {
			var r = document.createElement('tr');
			state.headers.forEach(function (h) {
				var td = document.createElement('td');
				var v = row[h] || '';
				td.textContent = v.length > 80 ? v.slice(0, 80) + '…' : v;
				r.appendChild(td);
			});
			tbody.appendChild(r);
		});
		t.appendChild(tbody);
		wrap.innerHTML = ''; wrap.appendChild(t);
	}

	function updateMappingSummary() {
		var el = $('[data-role="mapping-summary"]', root);
		var msgs = [];
		msgs.push(fmt(state.rowCount, ABMU.i18n.oneRow, ABMU.i18n.nRows) + ' in CSV');
		if (state.zipCount) msgs.push(fmt(state.zipCount, ABMU.i18n.oneImage, ABMU.i18n.nImages) + ' in ZIP');
		var mapped = Object.keys(state.mapping).length;
		msgs.push(mapped + ' column' + (mapped === 1 ? '' : 's') + ' mapped');
		el.textContent = msgs.join(' · ');
	}

	// ── Nav (back / next) ──────────────────────────────────
	$$('[data-nav]', root).forEach(function (btn) {
		btn.addEventListener('click', function () {
			var dir = btn.getAttribute('data-nav');
			var step = state.step + (dir === 'next' ? 1 : -1);
			step = Math.max(1, Math.min(5, step));
			if (dir === 'next' && state.step === 2) {
				if (!state.mapping.filename && !state.mapping.url) {
					showAlert('Please map either "Filename" (for ZIP) or "URL" (for remote fetch).', 'warn');
					return;
				}
				updateAllowlistPanel();
			}
			setStep(step);
		});
	});

	function updateAllowlistPanel() {
		var panel = $('[data-role="allowlist-panel"]', root);
		panel.hidden = !state.mapping.url;
	}

	// ── Options ────────────────────────────────────────────
	$$('[data-opt]', root).forEach(function (el) {
		el.addEventListener('change', function () {
			var key = el.getAttribute('data-opt');
			if (el.type === 'checkbox') state.options[key] = el.checked;
			else if (el.type === 'radio' && el.checked) state.options[key] = el.value;
		});
	});

	// ── Allowlist save ─────────────────────────────────────
	var saveBtn = $('[data-action="save-allowlist"]', root);
	if (saveBtn) {
		saveBtn.addEventListener('click', function () {
			var ta = $('[data-role="allowlist"]', root);
			var fd = new FormData();
			fd.append('action', 'abmu_save_allowlist');
			fd.append('nonce', ABMU.nonce);
			fd.append('allowlist', ta.value);
			fetch(ABMU.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (res && res.success) {
						ta.value = (res.data.allowlist || []).join('\n');
						var msg = $('[data-role="allowlist-saved"]', root);
						msg.hidden = false;
						setTimeout(function () { msg.hidden = true; }, 1800);
					} else {
						showAlert((res && res.data && res.data.message) || 'Save failed.', 'warn');
					}
				});
		});
	}

	// ── Step 3 → 4: start import ───────────────────────────
	$('[data-action="start"]', root).addEventListener('click', function () {
		clearAlert();
		var btn = this;
		btn.disabled = true;

		var fd = new FormData();
		fd.append('action', 'abmu_start');
		fd.append('nonce', ABMU.nonce);
		fd.append('job_id', state.jobId);
		Object.keys(state.mapping).forEach(function (k) {
			fd.append('mapping[' + k + ']', state.mapping[k]);
		});
		Object.keys(state.options).forEach(function (k) {
			var v = state.options[k];
			if (typeof v === 'boolean') { if (v) fd.append('options[' + k + ']', '1'); }
			else fd.append('options[' + k + ']', v);
		});

		fetch(ABMU.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (res) {
				btn.disabled = false;
				if (!res || !res.success) {
					showAlert((res && res.data && res.data.message) || 'Could not start.', 'warn');
					return;
				}
				state.progress = { done: 0, total: res.data.total, ok: 0, skipped: 0, failed: 0 };
				renderProgress(true);
				$('[data-role="log"]', root).innerHTML = '';
				setStep(4);
				state.running = true;
				runChunk();
			});
	});

	// ── Chunk loop ─────────────────────────────────────────
	function runChunk() {
		var fd = new FormData();
		fd.append('action', 'abmu_chunk');
		fd.append('nonce', ABMU.nonce);
		fd.append('job_id', state.jobId);

		fetch(ABMU.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (!res || !res.success) {
					state.running = false;
					showAlert((res && res.data && res.data.message) || 'Chunk failed.', 'warn');
					return;
				}
				var d = res.data;
				state.progress.done = d.done;
				state.progress.total = d.total;
				state.progress.ok = d.summary.success;
				state.progress.skipped = d.summary.skipped;
				state.progress.failed = d.summary.failed;
				renderProgress(false);
				appendLog(d.log);

				if (d.status === 'complete') {
					state.running = false;
					finalize();
				} else {
					// Small yield so the UI can paint between chunks.
					setTimeout(runChunk, 60);
				}
			})
			.catch(function (err) {
				state.running = false;
				showAlert('Network error: ' + err.message + ' — the job is paused. Refreshing the page will lose progress; contact support if this repeats.', 'warn');
			});
	}

	function renderProgress(initial) {
		var pct = state.progress.total ? Math.round(state.progress.done / state.progress.total * 100) : 0;
		var fill = $('[data-role="progress-fill"]', root);
		fill.style.width = Math.max(pct, initial ? 2 : 0) + '%';
		$('[data-role="progress-text"]', root).textContent = pct + '%';
		$('[data-role="stat-done"]', root).textContent = state.progress.done;
		$('[data-role="stat-total"]', root).textContent = state.progress.total;
		$('[data-role="stat-ok"]', root).textContent = state.progress.ok;
		$('[data-role="stat-skip"]', root).textContent = state.progress.skipped;
		$('[data-role="stat-fail"]', root).textContent = state.progress.failed;
	}

	function appendLog(entries) {
		if (!entries || !entries.length) return;
		var log = $('[data-role="log"]', root);
		entries.forEach(function (e) {
			var span = document.createElement('span');
			span.className = 'abmu__log-entry is-' + e.status;
			var line = '#' + e.row + ' · ' + (e.filename || '(unnamed)');
			if (e.status === 'ok' && e.attach) line += '  →  attachment #' + e.attach;
			if (e.status === 'skipped' && e.error) line += '  (' + e.error + ')';
			if (e.status === 'failed' && e.error) line += '  ✕  ' + e.error;
			span.textContent = line;
			log.appendChild(span);
		});
		log.scrollTop = log.scrollHeight;
	}

	// ── Step 4 → 5: finalize ───────────────────────────────
	function finalize() {
		var fd = new FormData();
		fd.append('action', 'abmu_finalize');
		fd.append('nonce', ABMU.nonce);
		fd.append('job_id', state.jobId);
		fetch(ABMU.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function () {
				renderReport();
				setStep(5);
			});
	}

	function renderReport() {
		var summary = $('[data-role="report-summary"]', root);
		summary.innerHTML = 'Done. Imported <strong>' + state.progress.ok + '</strong> of ' + state.progress.total +
			', skipped <strong>' + state.progress.skipped + '</strong>, failed <strong>' + state.progress.failed + '</strong>.';
		$('[data-role="final-ok"]', root).textContent = state.progress.ok;
		$('[data-role="final-skip"]', root).textContent = state.progress.skipped;
		$('[data-role="final-fail"]', root).textContent = state.progress.failed;

		// Build a compact table of just the log entries we accumulated in the DOM already.
		var report = $('[data-role="report-table"]', root);
		var log = $$('.abmu__log-entry', root);
		var t = document.createElement('table');
		t.innerHTML = '<thead><tr><th>#</th><th>File</th><th>Status</th><th>Detail</th></tr></thead>';
		var tbody = document.createElement('tbody');
		log.forEach(function (entry) {
			var status = entry.classList.contains('is-ok') ? 'ok' : entry.classList.contains('is-skip') ? 'skip' : 'fail';
			var text = entry.textContent;
			var parts = text.split(' · ');
			var num = (parts[0] || '').replace('#', '');
			var rest = (parts[1] || '').split('  ');
			var file = rest[0] || '';
			var detail = rest.slice(1).join(' ').trim();
			var tr = document.createElement('tr');
			tr.innerHTML = '<td>' + escapeHtml(num) + '</td>' +
				'<td>' + escapeHtml(file) + '</td>' +
				'<td class="status-' + status + '">' + status + '</td>' +
				'<td>' + escapeHtml(detail) + '</td>';
			tbody.appendChild(tr);
		});
		t.appendChild(tbody);
		report.innerHTML = '';
		report.appendChild(t);

		// Wire download button.
		var dl = $('[data-action="download-report"]', root);
		dl.href = ABMU.reportUrlBase + '&job_id=' + encodeURIComponent(state.jobId);
	}

	function escapeHtml(s) {
		return String(s || '').replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	// ── Reset ──────────────────────────────────────────────
	$('[data-action="reset"]', root).addEventListener('click', function () {
		if (state.running) return;
		// Cleanest reset: reload — clears file inputs, progress, log.
		window.location.href = window.location.href.split('#')[0];
	});

})();
