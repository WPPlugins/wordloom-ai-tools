(function () {
	'use strict';

	var cfg = window.wordloomAIFreeAdmin;
	var app = document.querySelector('.wl-ai-wrap');

	if (!cfg || !app || !window.wp || !wp.apiFetch) {
		return;
	}

	var posts = [];
	var pending = null;

	var statusEl = document.getElementById('wl-status');
	var tbody = document.getElementById('wl-posts');
	var modal = document.getElementById('wl-modal');
	var modalTitle = document.getElementById('wl-modal-title');
	var modalText = document.getElementById('wl-modal-text');
	var modalApply = document.getElementById('wl-modal-apply');
	var modalCancel = document.getElementById('wl-modal-cancel');
	var creditsEl = document.getElementById('wl-credits');
	var creditsText = document.getElementById('wl-credits-text');
	var creditsUpgrade = document.getElementById('wl-credits-upgrade');

	function plainText(html) {
		var div = document.createElement('div');
		div.innerHTML = html || '';
		return (div.textContent || '').replace(/ /g, ' ').trim();
	}

	function escapeHtml(value) {
		return value
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function toBlocks(text) {
		return text
			.split(/\n{2,}/)
			.map(function (paragraph) {
				return '<!-- wp:paragraph --><p>' +
					escapeHtml(paragraph.trim()).replace(/\n/g, '<br>') +
					'</p><!-- /wp:paragraph -->';
			})
			.join('\n\n');
	}

	var months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

	function monthLabel(free) {
		if (free && free.month) {
			var parts = free.month.split('-');
			var index = parseInt(parts[1], 10) - 1;
			if (months[index]) {
				return months[index];
			}
		}
		return months[new Date().getMonth()];
	}

	function resetLabel() {
		var now = new Date();
		var next = new Date(now.getFullYear(), now.getMonth() + 1, 1);
		return next.getDate() + ' ' + months[next.getMonth()];
	}

	function setStatus(message) {
		if (statusEl) {
			statusEl.textContent = message || '';
		}
	}

	function renderFree(free) {
		if (!creditsEl || !creditsText || !free) {
			return;
		}

		var text;

		if (free.left <= 0) {
			text = 'All ' + free.allowance + ' free actions for ' + monthLabel(free) + ' are used — resets ' + resetLabel() + '.';
		} else if (free.left <= 3) {
			text = 'Only ' + free.left + ' free action' + (free.left === 1 ? '' : 's') + ' left this month — resets ' + resetLabel() + '.';
		} else {
			text = monthLabel(free) + ': ' + free.left + ' of ' + free.allowance + ' free AI actions left.';
		}

		creditsText.textContent = text;
		creditsEl.classList.toggle('is-low', free.left <= 3);
		creditsEl.classList.toggle('is-empty', free.left <= 0);

		if (creditsUpgrade) {
			creditsUpgrade.hidden = free.left > 3;
		}
	}

	function loadCredits() {
		return fetch(cfg.endpoint, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({ task: 'balance', text: '', site: cfg.site })
		}).then(function (response) {
			return response.json();
		}).then(function (data) {
			if (data && data.free) {
				renderFree(data.free);
			}
		}).catch(function () {
			if (creditsText) {
				creditsText.textContent = 'Could not load the free allowance.';
			}
		});
	}

	function callAI(text) {
		return fetch(cfg.endpoint, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({ task: 'refresh', text: text, site: cfg.site })
		}).then(function (response) {
			return response.json().then(function (data) {
				return { ok: response.ok, data: data };
			});
		});
	}

	function limitCopy(code, allowance) {
		if (code === 'free_ip_limit') {
			return 'Free actions from this network are used up for today. The pool resets tomorrow. Pro gives this site its own monthly allowance, so you are never sharing the free pool again.';
		}

		if (code === 'free_busy') {
			return 'The free pool is full today. Free slots reset tomorrow. Pro runs on your own allowance and stays available when the free pool is busy.';
		}

		return 'You have used all ' + (allowance || 10) + ' free actions for this month. They reset on ' +
			resetLabel() + '. Pro keeps you writing now with 30–200 actions a month, new articles with AI images, bulk refresh and the layout library.';
	}

	function upgradeNotice(data) {
		var allowance = data && data.free ? data.free.allowance : 0;

		if (data && data.free) {
			renderFree(data.free);
		}

		var url = (data && data.upgrade_url) || cfg.upgradeUrl;

		if (statusEl) {
			statusEl.innerHTML = escapeHtml(limitCopy(data && data.code, allowance)) +
				' <a href="' + url + '" target="_blank" rel="noopener">See Pro plans</a>';
		}

		if (creditsUpgrade) {
			creditsUpgrade.hidden = false;
			creditsUpgrade.href = url;
		}
	}

	function updatePost(id, text) {
		return wp.apiFetch({
			path: '/wp/v2/posts/' + id,
			method: 'POST',
			data: { content: toBlocks(text) }
		});
	}

	function renderPosts() {
		if (!tbody) {
			return;
		}

		if (!posts.length) {
			tbody.innerHTML = '<tr><td colspan="4">No posts found.</td></tr>';
			return;
		}

		tbody.innerHTML = posts.map(function (post) {
			var title = post.title && post.title.raw ? post.title.raw : '(no title)';
			var date = new Date(post.date).toLocaleDateString();
			return '<tr data-id="' + post.id + '">' +
				'<td><a class="wl-title" href="' + post.link + '" target="_blank" rel="noopener">' + escapeHtml(title) + '</a>' +
				'<span class="wl-sub">' + post.id + '</span></td>' +
				'<td>' + date + '</td>' +
				'<td>' + post.status + '</td>' +
				'<td><button type="button" class="button wl-refresh" data-id="' + post.id + '">Refresh</button></td>' +
				'</tr>';
		}).join('');
	}

	function loadPosts() {
		wp.apiFetch({ path: '/wp/v2/posts?per_page=20&context=edit&orderby=date&order=desc' })
			.then(function (result) {
				posts = result;
				renderPosts();
			})
			.catch(function () {
				if (tbody) {
					tbody.innerHTML = '<tr><td colspan="4">Could not load posts.</td></tr>';
				}
			});
	}

	function openPreview(post, text) {
		pending = { id: post.id, text: text };
		modalTitle.textContent = 'Review: ' + (post.title && post.title.raw ? post.title.raw : post.id);
		modalText.value = text;
		modal.hidden = false;
		modalText.focus();
	}

	function closePreview() {
		modal.hidden = true;
		pending = null;
	}

	function refreshOne(post) {
		var source = plainText(post.content && post.content.raw);

		if (source.length < 120) {
			setStatus('"' + (post.title.raw || post.id) + '" is too short for a meaningful refresh.');
			return;
		}

		setStatus('Refreshing "' + (post.title.raw || post.id) + '…"');

		callAI(source).then(function (response) {
			if (!response.ok) {
				if (response.data && (response.data.code === 'free_exhausted' || response.data.code === 'free_ip_limit' || response.data.code === 'free_busy' || response.data.code === 'pro_required')) {
					upgradeNotice(response.data);
					return;
				}

				setStatus((response.data && response.data.error) || 'Request failed.');
				return;
			}

			if (response.data && response.data.free) {
				renderFree(response.data.free);
			}

			openPreview(post, response.data.result);
			setStatus('');
		}).catch(function () {
			setStatus('Network error. Please try again.');
		});
	}

	if (tbody) {
		tbody.addEventListener('click', function (event) {
			var button = event.target.closest('.wl-refresh');

			if (!button) {
				return;
			}

			var id = parseInt(button.getAttribute('data-id'), 10);
			var post = posts.filter(function (item) { return item.id === id; })[0];

			if (post) {
				refreshOne(post);
			}
		});
	}

	if (modalCancel) {
		modalCancel.addEventListener('click', closePreview);
	}

	if (modalApply) {
		modalApply.addEventListener('click', function () {
			if (!pending) {
				return;
			}

			modalApply.disabled = true;
			setStatus('Saving…');

			updatePost(pending.id, modalText.value).then(function () {
				setStatus('Saved.');
				modalApply.disabled = false;
				closePreview();
			}).catch(function (error) {
				modalApply.disabled = false;
				setStatus(error.message || 'Could not save.');
			});
		});
	}

	loadPosts();
	loadCredits();
})();
