/* FICTBASE Admin Scripts */

(function () {
	'use strict';

	// ── WP Media picker for cover image fields ──────────────────────────────
	document.querySelectorAll('.fb-media-picker').forEach(function (btn) {
		btn.addEventListener('click', function (e) {
			e.preventDefault();
			var targetId = btn.dataset.target;
			var frame = wp.media({
				title: 'Choose Cover Image',
				button: { text: 'Use this image' },
				multiple: false,
				library: { type: 'image' },
			});
			frame.on('select', function () {
				var attachment = frame.state().get('selection').first().toJSON();
				var input = document.getElementById(targetId);
				if (input) {
					input.value = attachment.url;
					input.dispatchEvent(new Event('change'));
				}
			});
			frame.open();
		});
	});

	// ── Story edit: character counter ──────────────────────────────────────
	var titleInput = document.getElementById('fb-title');
	var titleCount = document.getElementById('fb-title-count');
	if (titleInput && titleCount) {
		titleInput.addEventListener('input', function () {
			titleCount.textContent = this.value.length;
			fbUpdateProgress();
		});
	}

	// ── Story edit: cover image live preview ───────────────────────────────
	var coverInput   = document.getElementById('fb-cover');
	var coverPreview = document.getElementById('fb-cover-preview');
	var coverDrop    = document.getElementById('fb-cover-drop');
	var placeholder  = document.getElementById('fb-cover-placeholder');

	function fbRefreshCoverPreview(url) {
		if (!url) return;
		if (coverPreview) {
			coverPreview.src = url;
			coverPreview.style.display = 'block';
			if (placeholder) placeholder.style.display = 'none';
			if (coverDrop) coverDrop.classList.add('has-image');
		}
		fbUpdateProgress();
	}

	if (coverInput) {
		coverInput.addEventListener('input',  function () { fbRefreshCoverPreview(this.value.trim()); });
		coverInput.addEventListener('change', function () { fbRefreshCoverPreview(this.value.trim()); });
	}

	// ── Story edit: status card highlight ─────────────────────────────────
	document.querySelectorAll('.fb-status-item input[type=radio]').forEach(function (radio) {
		radio.addEventListener('change', function () {
			document.querySelectorAll('.fb-status-label').forEach(function (lbl) {
				lbl.style.borderColor = '';
				lbl.style.background  = '';
			});
			if (this.checked) {
				var colors = {
					draft:     { border: '#6b7280', bg: '#f3f4f6' },
					ongoing:   { border: '#16a34a', bg: '#f0fdf4' },
					completed: { border: '#2563eb', bg: '#eff6ff' },
					hiatus:    { border: '#d97706', bg: '#fffbeb' },
				};
				var c = colors[this.value];
				if (c) {
					var lbl = this.nextElementSibling;
					lbl.style.borderColor = c.border;
					lbl.style.background  = c.bg;
				}
			}
			fbUpdateProgress();
		});
	});

	// ── Story edit: completion progress bar ───────────────────────────────
	function fbUpdateProgress() {
		var score = 0;
		var total = 4;
		if (titleInput && titleInput.value.trim().length > 2) score++;
		if (coverInput && coverInput.value.trim().length > 5) score++;
		var genreChecked  = document.querySelector('input[name="genre"]:checked');
		if (genreChecked) score++;
		var statusChecked = document.querySelector('input[name="story_status"]:checked');
		if (statusChecked && statusChecked.value !== 'draft') score++;
		var pct      = Math.round((score / total) * 100);
		var fill     = document.getElementById('fb-progress-fill');
		var pctLabel = document.getElementById('fb-progress-pct');
		if (fill)     fill.style.width    = pct + '%';
		if (pctLabel) pctLabel.textContent = pct + '%';
	}

	document.querySelectorAll('.fb-genre-item input[type=radio]').forEach(function (r) {
		r.addEventListener('change', fbUpdateProgress);
	});

	fbUpdateProgress();
}());
