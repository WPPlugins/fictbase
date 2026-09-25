/* FICTBASE reader scripts */

(function () {
	'use strict';

	var data    = window.fictbaseData || {};
	var reader  = document.getElementById('fb-reader');
	var content = document.getElementById('fb-reader-content');

	// -------------------------------------------------------------------------
	// Apply reading setting classes
	// -------------------------------------------------------------------------
	if (reader) {
		if (data.fontSizeClass) {
			reader.classList.remove('fb-font-small', 'fb-font-medium', 'fb-font-large');
			reader.classList.add(data.fontSizeClass);
		}
		if (data.readingWidthClass) {
			reader.classList.remove('fb-width-narrow', 'fb-width-medium', 'fb-width-wide');
			reader.classList.add(data.readingWidthClass);
		}
		if (data.themeClass) {
			reader.classList.remove('fb-theme-light', 'fb-theme-dark', 'fb-theme-auto');
			reader.classList.add(data.themeClass);
		}
	}

	// -------------------------------------------------------------------------
	// Reading progress bar
	// -------------------------------------------------------------------------
	var progressBar = document.getElementById('fb-progress-bar');

	function getScrollPct() {
		if (!content) return 0;
		var rect     = content.getBoundingClientRect();
		var total    = rect.height;
		var scrolled = Math.max(0, -rect.top);
		var visible  = window.innerHeight;
		return total > visible
			? Math.min(100, Math.round((scrolled / (total - visible)) * 100))
			: 100;
	}

	if (progressBar && content) {
		function updateProgress() {
			var pct = getScrollPct();
			progressBar.style.width = pct + '%';
			progressBar.setAttribute('aria-valuenow', pct);
		}
		window.addEventListener('scroll', updateProgress, { passive: true });
		updateProgress();
	}

	// -------------------------------------------------------------------------
	// Track chapter view via REST (fires once, after 5s of reading)
	// -------------------------------------------------------------------------
	var tracked = false;
	if (data.apiUrl && content) {
		var chapterId = content.dataset.chapterId;
		if (chapterId) {
			setTimeout(function () {
				if (tracked) { return; }
				tracked = true;
				fetch(data.apiUrl + '/chapters/' + chapterId + '/view', {
					method: 'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': data.nonce || '' },
				}).catch(function () {});
			}, 5000);
		}
	}

	// -------------------------------------------------------------------------
	// Bookmarks — localStorage for everyone, DB sync for logged-in users
	// -------------------------------------------------------------------------

	var BM_PREFIX = 'fictbase_bm_';
	var chMeta    = window.fbChapterMeta; // set by chapter-single.php inline script

	// localStorage helpers
	function lsGet(storyId) {
		try { return JSON.parse(localStorage.getItem(BM_PREFIX + storyId) || 'null'); }
		catch (e) { return null; }
	}
	function lsSet(storyId, bm) {
		try { localStorage.setItem(BM_PREFIX + storyId, JSON.stringify(bm)); } catch (e) {}
	}
	function lsRemove(storyId) {
		try { localStorage.removeItem(BM_PREFIX + storyId); } catch (e) {}
	}
	function lsGetAll() {
		var bms = [];
		try {
			for (var i = 0; i < localStorage.length; i++) {
				var k = localStorage.key(i);
				if (k && k.indexOf(BM_PREFIX) === 0) {
					var v = JSON.parse(localStorage.getItem(k) || 'null');
					if (v) { bms.push(v); }
				}
			}
		} catch (e) {}
		return bms.sort(function (a, b) {
			return new Date(b.saved_at) - new Date(a.saved_at);
		});
	}

	// HTML-escape helper (used when building innerHTML strings)
	function escHtml(str) {
		return String(str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	// Set when the reader removes the bookmark by hand. Without it the 30s
	// scroll autosave — or the pagehide beacon — would put back what they just
	// deleted, and the button would look broken for the second time.
	var bmDismissed = false;

	// Save to localStorage + (if logged in) also DB
	// useBeacon=true only for pagehide — passes nonce as query param since
	// sendBeacon cannot send custom headers (X-WP-Nonce would be dropped)
	function saveBookmark(scrollPct, useBeacon) {
		if (!chMeta || bmDismissed) { return; }

		lsSet(chMeta.storyId, {
			story_id:        chMeta.storyId,
			story_title:     chMeta.storyTitle,
			story_slug:      chMeta.storySlug,
			cover_image_url: chMeta.coverImageUrl,
			chapter_id:      chMeta.chapterId,
			chapter_number:  chMeta.chapterNumber,
			chapter_title:   chMeta.chapterTitle,
			scroll_pct:      scrollPct,
			saved_at:        new Date().toISOString(),
		});

		if (data.isLoggedIn && data.apiUrl) {
			var payload = JSON.stringify({
				story_id:   chMeta.storyId,
				chapter_id: chMeta.chapterId,
				scroll_pct: scrollPct,
			});
			if (useBeacon && navigator.sendBeacon) {
				// Nonce goes in query string because sendBeacon can't set headers
				navigator.sendBeacon(
					data.apiUrl + '/bookmarks?_wpnonce=' + encodeURIComponent(data.nonce || ''),
					new Blob([payload], { type: 'application/json' })
				);
			} else {
				fetch(data.apiUrl + '/bookmarks', {
					method: 'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': data.nonce || '' },
					body: payload,
					keepalive: true,
				}).catch(function () {});
			}
		}
	}

	// The other half of the toggle: forget this story's place everywhere it was
	// written. The DELETE is fire-and-forget for the same reason the POST is —
	// localStorage is what the button reads back on the next page load.
	function removeBookmark() {
		if (!chMeta) { return; }

		lsRemove(chMeta.storyId);

		if (data.isLoggedIn && data.apiUrl) {
			fetch(data.apiUrl + '/bookmarks/' + chMeta.storyId, {
				method: 'DELETE',
				headers: { 'X-WP-Nonce': data.nonce || '' },
			}).catch(function () {});
		}
	}

	// Auto-save on scroll (debounced 30s) — use fetch so nonce header works
	var bmTimer = null;
	if (chMeta && content) {
		window.addEventListener('scroll', function () {
			clearTimeout(bmTimer);
			bmTimer = setTimeout(function () { saveBookmark(getScrollPct(), false); }, 30000);
		}, { passive: true });

		// pagehide: use beacon (fetch is unreliable on tab close), nonce via query param
		window.addEventListener('pagehide', function () { saveBookmark(getScrollPct(), true); });
	}

	// Manual bookmark button — a toggle, visible to all users
	var bmBtn = document.getElementById('fb-bookmark-btn');
	if (bmBtn && chMeta) {
		var bmSaved      = false;
		var bmToast      = null;
		var bmToastTimer = null;

		// A short confirmation next to the button. The filled icon says what
		// the state is; this says what just changed, which a colour swap on a
		// 18px icon does not.
		function bmSay(message) {
			if (!bmToast) {
				bmToast = document.createElement('span');
				bmToast.className = 'fb-bm-toast';
				bmToast.setAttribute('role', 'status');
				(bmBtn.parentNode || bmBtn).appendChild(bmToast);
			}
			bmToast.textContent = message;
			// Two frames: the element has to be in the DOM without the class
			// before the class goes on, or there is nothing to transition from.
			requestAnimationFrame(function () {
				bmToast.classList.add('fb-bm-toast--on');
			});
			clearTimeout(bmToastTimer);
			bmToastTimer = setTimeout(function () {
				bmToast.classList.remove('fb-bm-toast--on');
			}, 2400);
		}

		function bmSetState(saved, atChapter) {
			bmSaved = !!saved;
			bmBtn.classList.toggle('fb-bookmark-btn--saved', bmSaved);
			bmBtn.setAttribute('aria-pressed', bmSaved ? 'true' : 'false');
			bmBtn.setAttribute('aria-label', bmSaved ? 'Remove bookmark' : 'Save bookmark');
			bmBtn.title = bmSaved
				? (atChapter ? 'Saved at Ch.' + atChapter + ' — click to remove' : 'Saved — click to remove')
				: 'Save my place';
		}

		var existing = lsGet(chMeta.storyId);
		bmSetState(!!existing, existing && existing.chapter_number);

		// For a signed-in reader the server is the authority: their bookmark
		// may have been saved on another device, where this browser's
		// localStorage knows nothing about it.
		if (data.isLoggedIn && data.apiUrl) {
			fetch(data.apiUrl + '/bookmarks/' + chMeta.storyId, {
				headers: { 'X-WP-Nonce': data.nonce || '' },
			}).then(function (res) {
				return res.ok ? res.json() : null;
			}).then(function (bm) {
				if (bm && bm.chapter_id && !bmDismissed) {
					bmSetState(true, bm.chapter_number);
				}
			}).catch(function () {});
		}

		bmBtn.addEventListener('click', function () {
			if (bmSaved) {
				removeBookmark();
				bmDismissed = true;   // and the autosave leaves it alone
				bmSetState(false);
				bmSay('Bookmark removed');
				return;
			}

			bmDismissed = false;
			saveBookmark(getScrollPct(), false);
			bmSetState(true, chMeta.chapterNumber);
			bmSay(chMeta.chapterNumber ? 'Saved at Ch.' + chMeta.chapterNumber : 'Place saved');

			// Brief pulse to confirm the click registered
			bmBtn.classList.add('fb-bookmark-btn--pulse');
			setTimeout(function () { bmBtn.classList.remove('fb-bookmark-btn--pulse'); }, 600);
		});
	}

	// -------------------------------------------------------------------------
	// Story page — inject "Continue" button for logged-out readers (localStorage)
	// -------------------------------------------------------------------------
	var lsInjectEl = document.getElementById('fb-ls-inject');
	if (lsInjectEl && !data.isLoggedIn) {
		var injectStoryId   = lsInjectEl.dataset.storyId;
		var injectStorySlug = lsInjectEl.dataset.storySlug;
		if (injectStoryId) {
			var storedBm = lsGet(injectStoryId);
			if (storedBm && storedBm.chapter_number) {
				var contUrl = (data.homeUrl || '') + '/story/' + injectStorySlug
					+ '/chapter/' + storedBm.chapter_number + '/';

				var contBtn = document.createElement('a');
				contBtn.href      = contUrl;
				contBtn.className = 'fb-btn fb-btn--primary fb-btn--lg';
				contBtn.innerHTML = '&#9654;&nbsp;Continue &mdash; Ch.' + storedBm.chapter_number;

				var startBtn = document.getElementById('fb-start-btn');
				var actionsEl = lsInjectEl.parentNode;
				// Insert continue button before the hidden inject marker
				actionsEl.insertBefore(contBtn, lsInjectEl);

				// Downgrade "Start Reading" to outline style
				if (startBtn) {
					startBtn.className = 'fb-btn fb-btn--outline';
					startBtn.innerHTML = startBtn.innerHTML.replace('Start Reading', 'Start from beginning');
				}
			}
		}
	}

	// -------------------------------------------------------------------------
	// My Bookmarks page — logged-out users (render from localStorage)
	// -------------------------------------------------------------------------
	var bpLsContainer = document.getElementById('fb-bookmarks-ls');
	if (bpLsContainer) {
		var allBms = lsGetAll();
		if (allBms.length === 0) {
			bpLsContainer.innerHTML =
				'<p class="fb-bookmarks-empty">No bookmarks yet. '
				+ 'Start reading a story to save your place automatically.</p>';
		} else {
			var html = '';
			allBms.forEach(function (bm) {
				var chUrl   = (data.homeUrl || '') + '/story/' + bm.story_slug
					+ '/chapter/' + bm.chapter_number + '/';
				var dateStr = '';
				try { dateStr = new Date(bm.saved_at).toLocaleDateString(); } catch (e) {}

				html += '<div class="fb-bookmark-card" data-story-id="' + bm.story_id + '">';

				if (bm.cover_image_url) {
					html += '<div class="fb-bookmark-card__cover">'
						+ '<img src="' + escHtml(bm.cover_image_url) + '" '
						+ 'alt="' + escHtml(bm.story_title) + '" loading="lazy"></div>';
				} else {
					html += '<div class="fb-bookmark-card__cover fb-bookmark-card__cover--empty"></div>';
				}

				html += '<div class="fb-bookmark-card__info">';
				html += '<h3 class="fb-bookmark-card__title">' + escHtml(bm.story_title) + '</h3>';
				html += '<p class="fb-bookmark-card__pos">Chapter ' + bm.chapter_number
					+ ' &middot; ' + bm.scroll_pct + '% through</p>';
				if (dateStr) {
					html += '<p class="fb-bookmark-card__date">Saved ' + escHtml(dateStr) + '</p>';
				}
				html += '<div class="fb-bookmark-card__actions">';
				html += '<a href="' + escHtml(chUrl) + '" class="fb-btn fb-btn--primary fb-btn--sm">'
					+ 'Continue Reading</a>';
				html += '<button class="fb-btn fb-btn--ghost fb-btn--sm fb-bm-remove" '
					+ 'data-story-id="' + bm.story_id + '">Remove</button>';
				html += '</div></div></div>';
			});
			bpLsContainer.innerHTML = html;

			// Remove button handler
			bpLsContainer.addEventListener('click', function (e) {
				var btn = e.target.closest('.fb-bm-remove');
				if (!btn) { return; }
				var sid  = btn.dataset.storyId;
				lsRemove(sid);
				var card = bpLsContainer.querySelector('[data-story-id="' + sid + '"]');
				if (card) { card.remove(); }
				if (!bpLsContainer.querySelector('.fb-bookmark-card')) {
					bpLsContainer.innerHTML =
						'<p class="fb-bookmarks-empty">No bookmarks yet. '
						+ 'Start reading a story to save your place automatically.</p>';
				}
			});
		}
	}

	// -------------------------------------------------------------------------
	// My Bookmarks page — logged-in users (server-rendered, JS handles remove)
	// -------------------------------------------------------------------------
	var bpDbContainer = document.getElementById('fb-bookmarks-db');
	if (bpDbContainer && data.isLoggedIn) {
		bpDbContainer.addEventListener('click', function (e) {
			var btn = e.target.closest('.fb-bm-remove');
			if (!btn) { return; }
			var sid = btn.dataset.storyId;

			fetch(data.apiUrl + '/bookmarks/' + sid, {
				method: 'DELETE',
				headers: { 'X-WP-Nonce': data.nonce || '' },
			}).then(function () {
				lsRemove(sid); // also clear local copy
				var card = bpDbContainer.querySelector('[data-story-id="' + sid + '"]');
				if (card) { card.remove(); }
				if (!bpDbContainer.querySelector('.fb-bookmark-card')) {
					bpDbContainer.outerHTML =
						'<p class="fb-bookmarks-empty">No bookmarks yet. '
						+ 'Start reading a story to save your place automatically.</p>';
				}
			}).catch(function () {
				alert('Could not remove bookmark. Please try again.');
			});
		});
	}

}());
