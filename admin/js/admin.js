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

/**
 * The live net breakdown beside a price field.
 *
 * The FICTBASE line is always zero and is always drawn. That row is the entire
 * pitch, and it lands hardest next to a number the writer is currently typing.
 */
(function () {
	'use strict';

	var strings = (window.fictbasePricing || {});

	function money(cents, el) {
		var unit   = parseInt(el.dataset.fbUnit, 10) || 100;
		var symbol = el.dataset.fbSymbol || '';
		var amount = unit === 1
			? String(Math.round(cents))
			: (cents / unit).toFixed(2);

		return symbol ? symbol + amount : amount + ' ' + (el.dataset.fbCode || '');
	}

	function render(el) {
		var target = document.getElementById(el.dataset.fbBreakdown);
		if (!target) return;

		var unit  = parseInt(el.dataset.fbUnit, 10) || 100;
		var raw   = el.value.replace(/[^0-9.]/g, '');
		var cents = raw === '' ? 0 : Math.round(parseFloat(raw) * unit);

		if (!cents || isNaN(cents)) {
			target.innerHTML = '';
			return;
		}

		var min = parseInt(el.dataset.fbMin, 10);
		var max = parseInt(el.dataset.fbMax, 10);

		if (cents < min || cents > max) {
			target.innerHTML = '<span style="color:#b32d2e">'
				+ (strings.outOfBounds || '')
					.replace('%1$s', money(min, el))
					.replace('%2$s', money(max, el))
				+ '</span>';
			return;
		}

		var fee = Math.round(cents * parseFloat(el.dataset.fbFeePercent) / 100)
			+ parseInt(el.dataset.fbFeeFixed, 10);
		var net = Math.max(0, cents - fee);

		target.innerHTML =
			'<strong>' + (strings.youReceive || '').replace('%s', money(net, el)) + '</strong><br>'
			+ '<span style="display:inline-block;min-width:150px;color:#71717a">'
			+ (strings.stripeFee || '') + '</span>&minus;' + money(fee, el) + '<br>'
			+ '<span style="display:inline-block;min-width:150px;color:#71717a">FICTBASE</span>'
			+ '&minus;' + money(0, el)
			+ ' <span style="color:#15803d;font-weight:600">' + (strings.always || '') + '</span><br>'
			+ '<span style="font-size:0.95em;color:#71717a">' + (strings.estimate || '') + '</span>';
	}

	document.querySelectorAll('[data-fb-price]').forEach(function (el) {
		el.addEventListener('input', function () { render(el); });
		render(el);
	});
}());

/**
 * Price fields belong to paid work only.
 *
 * The access level is chosen in the same form, so the block follows the
 * dropdown rather than waiting for a save. PHP renders the correct opening
 * state, which keeps the page honest with JavaScript switched off.
 */
(function () {
	'use strict';

	document.querySelectorAll('[data-fb-price-block]').forEach(function (block) {
		var select = document.getElementById(block.dataset.fbAccess);
		if (!select) {
			return;
		}

		// A chapter set to "Same as the story" is only paid if the story is.
		var storyPaid = block.dataset.fbStoryPaid === '1';

		function sync() {
			var level = select.value;
			var show  = level === 'paid' || (level === 'inherit' && storyPaid);
			block.style.display = show ? '' : 'none';
		}

		select.addEventListener('change', sync);
		sync();
	});
}());
