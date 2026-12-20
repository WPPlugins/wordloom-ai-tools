(function () {
	'use strict';

	var cfg = window.wordloomAIFreeAlt;
	var rowsEl = document.getElementById('wl-alt-rows');

	if (!cfg || !rowsEl || !window.wp || !wp.apiFetch) {
		return;
	}

	var MAX = 10;
	var PER_PAGE = 20;
	var LIMIT_CODES = ['free_exhausted', 'free_ip_limit', 'free_busy', 'credits_exhausted', 'pro_required'];

	var page = 1;
	var pages = 1;
	var items = [];
	var drafts = {};

	var allBox = document.getElementById('wl-alt-all');
	var genBtn = document.getElementById('wl-alt-generate');
	var saveBtn = document.getElementById('wl-alt-save');
	var statusEl = document.getElementById('wl-alt-status');
	var countEl = document.getElementById('wl-alt-count');
	var pager = document.getElementById('wl-alt-pager');
	var pageEl = document.getElementById('wl-alt-page');
	var prevBtn = document.getElementById('wl-alt-prev');
	var nextBtn = document.getElementById('wl-alt-next');

	function errorText(error, fallback) {
		var text = error && (error.error || error.message);

		if (!text || /<[a-z][\s\S]*>/i.test(text)) {
			return fallback;
		}

		return text;
	}

	function escapeHtml(value) {
		return String(value == null ? '' : value)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function setStatus(text, html) {
		if (!statusEl) {
			return;
		}

		if (html) {
			statusEl.innerHTML = html;
		} else {
			statusEl.textContent = text || '';
		}
	}

	function checked() {
		return Array.prototype.slice.call(rowsEl.querySelectorAll('.wl-alt-check:checked')).map(function (box) {
			return parseInt(box.value, 10);
		});
	}

	function syncButtons() {
		var count = checked().length;

		genBtn.disabled = count === 0;
		genBtn.textContent = count ? 'Generate for selected (' + count + ')' : 'Generate for selected';
		saveBtn.disabled = Object.keys(drafts).length === 0;

		Array.prototype.forEach.call(rowsEl.querySelectorAll('.wl-alt-check'), function (box) {
			box.disabled = !box.checked && count >= MAX;
		});

		if (allBox) {
			allBox.checked = count > 0 && count === Math.min(MAX, items.length);
		}
	}

	function render() {
		if (!items.length) {
			rowsEl.innerHTML = '<tr><td colspan="3">' + (page > 1 ? 'No more images on this page.' : 'Every image has alt text. Nice work.') + '</td></tr>';
			syncButtons();
			return;
		}

		rowsEl.innerHTML = items.map(function (item) {
			var draft = Object.prototype.hasOwnProperty.call(drafts, item.id) ? drafts[item.id] : null;

			return '<tr data-id="' + item.id + '">' +
				'<th scope="row" class="check-column"><input type="checkbox" class="wl-alt-check" value="' + item.id + '" aria-label="Select ' + escapeHtml(item.file) + '"></th>' +
				'<td class="wl-alt-thumb-col">' +
					(item.thumb ? '<img class="wl-alt-thumb" src="' + escapeHtml(item.thumb) + '" alt="" loading="lazy">' : '') +
					'<a class="wl-sub" href="' + escapeHtml(item.edit) + '" target="_blank" rel="noopener">' + escapeHtml(item.file || item.title) + '</a>' +
					(item.context ? '<span class="wl-sub">' + escapeHtml(item.context) + '</span>' : '') +
				'</td>' +
				'<td><textarea class="wl-alt-input" rows="2" maxlength="200" placeholder="Select the image and press Generate, or type your own.">' + escapeHtml(draft || '') + '</textarea>' +
					'<span class="wl-sub wl-alt-note"></span></td>' +
				'</tr>';
		}).join('');

		syncButtons();
	}

	function load() {
		rowsEl.innerHTML = '<tr><td colspan="3">Loading…</td></tr>';

		return wp.apiFetch({ path: '/wordloom-ai-tools/v1/alt/missing?per_page=' + PER_PAGE + '&page=' + page }).then(function (data) {
			items = data.items || [];
			pages = Math.max(1, data.pages || 1);

			if (countEl) {
				countEl.textContent = data.total ? '(' + data.total + ')' : '';
			}

			if (pager) {
				pager.hidden = pages <= 1;
				pageEl.textContent = 'Page ' + page + ' of ' + pages;
				prevBtn.disabled = page <= 1;
				nextBtn.disabled = page >= pages;
			}

			render();
		}).catch(function () {
			rowsEl.innerHTML = '<tr><td colspan="3">Could not load images.</td></tr>';
		});
	}

	function rowFor(id) {
		return rowsEl.querySelector('tr[data-id="' + id + '"]');
	}

	function generate() {
		var ids = checked().slice(0, MAX);

		if (!ids.length) {
			return;
		}

		genBtn.disabled = true;
		setStatus('Writing alt text for ' + ids.length + ' image' + (ids.length === 1 ? '' : 's') + '…');

		wp.apiFetch({
			path: '/wordloom-ai-tools/v1/alt/generate',
			method: 'POST',
			data: { ids: ids }
		}).then(function (data) {
			var results = data.results || {};
			var errors = data.errors || {};
			var done = 0;

			ids.forEach(function (id) {
				var row = rowFor(id);

				if (!row) {
					return;
				}

				var note = row.querySelector('.wl-alt-note');
				var box = row.querySelector('.wl-alt-check');

				if (Object.prototype.hasOwnProperty.call(results, String(id))) {
					drafts[id] = results[String(id)];
					row.querySelector('.wl-alt-input').value = drafts[id];
					note.textContent = drafts[id] === '' ? 'Looks decorative — leaving it empty is correct.' : 'Review, then save.';
					row.classList.add('wl-alt-ready');
					box.checked = false;
					done++;
				} else if (errors[id]) {
					note.textContent = errors[id];
				}
			});

			var left = data.free && typeof data.free.left === 'number' ? ' ' + data.free.left + ' free actions left this month.' : '';
			setStatus(done + ' ready to save.' + left);
		}).catch(function (error) {
			var code = error && error.code;

			if (LIMIT_CODES.indexOf(code) !== -1) {
				var url = error.upgrade_url || error.buy_url || cfg.upgradeUrl;
				setStatus('', escapeHtml(error.error || error.message || 'The AI allowance is used up.') +
					' <a href="' + escapeHtml(url) + '" target="_blank" rel="noopener">See Pro plans</a>');
				return;
			}

			setStatus(errorText(error, 'Something went wrong. Please try again.'));
		}).then(syncButtons);
	}

	function save() {
		var payload = Object.keys(drafts).map(function (id) {
			var row = rowFor(id);
			var value = row ? row.querySelector('.wl-alt-input').value.trim() : drafts[id];

			return { id: parseInt(id, 10), alt: value };
		});

		if (!payload.length) {
			return;
		}

		saveBtn.disabled = true;
		setStatus('Saving…');

		wp.apiFetch({
			path: '/wordloom-ai-tools/v1/alt/save',
			method: 'POST',
			data: { items: payload }
		}).then(function (data) {
			var saved = (data && data.saved) || [];

			saved.forEach(function (id) {
				delete drafts[id];
			});

			setStatus('Saved alt text for ' + saved.length + ' image' + (saved.length === 1 ? '' : 's') + '.');

			return load();
		}).catch(function (error) {
			setStatus(errorText(error, 'Could not save.'));
			syncButtons();
		});
	}

	rowsEl.addEventListener('change', function (event) {
		if (event.target.classList.contains('wl-alt-check')) {
			syncButtons();
		}
	});

	rowsEl.addEventListener('input', function (event) {
		if (!event.target.classList.contains('wl-alt-input')) {
			return;
		}

		var row = event.target.closest('tr');
		drafts[row.getAttribute('data-id')] = event.target.value;
		syncButtons();
	});

	if (allBox) {
		allBox.addEventListener('change', function () {
			var boxes = rowsEl.querySelectorAll('.wl-alt-check');

			Array.prototype.forEach.call(boxes, function (box, index) {
				box.checked = allBox.checked && index < MAX;
			});

			syncButtons();
		});
	}

	genBtn.addEventListener('click', generate);
	saveBtn.addEventListener('click', save);

	if (prevBtn && nextBtn) {
		prevBtn.addEventListener('click', function () {
			if (page > 1) {
				page--;
				load();
			}
		});

		nextBtn.addEventListener('click', function () {
			if (page < pages) {
				page++;
				load();
			}
		});
	}

	// Lets Wordloom AI Pro refresh the list after a whole-library run.
	window.wordloomAltReload = load;

	load();
})();
