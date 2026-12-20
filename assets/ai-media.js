(function () {
	'use strict';

	if (!window.wp || !wp.apiFetch) {
		return;
	}

	var cfg = window.wordloomAIFreeMedia || {};
	var LIMIT_CODES = ['free_exhausted', 'free_ip_limit', 'free_busy', 'credits_exhausted', 'pro_required'];

	function altField(button) {
		var scope = button.closest('.attachment-details, .media-modal, form#post, .compat-item') || document;
		var root = button.closest('.media-modal') || scope;

		return root.querySelector('[data-setting="alt"] textarea, [data-setting="alt"] input, #attachment_alt') ||
			document.querySelector('#attachment_alt');
	}

	function setMessage(button, text, html) {
		var msg = button.parentNode && button.parentNode.querySelector('.wl-alt-msg');

		if (!msg) {
			return;
		}

		if (html) {
			msg.innerHTML = html;
		} else {
			msg.textContent = text || '';
		}
	}

	function errorText(error, fallback) {
		var text = error && (error.error || error.message);

		if (!text || /<[a-z][\s\S]*>/i.test(text)) {
			return fallback;
		}

		return text;
	}

	function escapeHtml(value) {
		return String(value)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function generate(button) {
		var id = parseInt(button.getAttribute('data-id'), 10);

		if (!id || button.disabled) {
			return;
		}

		button.disabled = true;
		setMessage(button, 'Looking at the image…');

		wp.apiFetch({
			path: '/wordloom-ai-tools/v1/alt/generate',
			method: 'POST',
			data: { ids: [id] }
		}).then(function (data) {
			var alt = data && data.results ? data.results[String(id)] : undefined;

			if (typeof alt !== 'string') {
				var err = data && data.errors && data.errors[id];
				throw { message: err || 'No alt text was returned. Please try again.' };
			}

			var field = altField(button);

			if (field) {
				field.value = alt;
				field.dispatchEvent(new Event('input', { bubbles: true }));
				field.dispatchEvent(new Event('change', { bubbles: true }));
			}

			return wp.apiFetch({
				path: '/wordloom-ai-tools/v1/alt/save',
				method: 'POST',
				data: { items: [{ id: id, alt: alt }] }
			}).then(function () {
				var left = data.free && typeof data.free.left === 'number' ? ' ' + data.free.left + ' free actions left this month.' : '';
				setMessage(button, alt === ''
					? 'This looks decorative, so the alt text was left empty.' + left
					: 'Alt text added — edit it above if needed.' + left);
			});
		}).catch(function (error) {
			var data = error && error.data ? error.data : error;
			var code = (error && error.code) || (data && data.code);

			if (LIMIT_CODES.indexOf(code) !== -1) {
				var url = (data && (data.upgrade_url || data.buy_url)) || cfg.upgradeUrl;
				setMessage(button, '', escapeHtml((error && (error.message || error.error)) || 'The AI allowance is used up.') +
					' <a href="' + escapeHtml(url) + '" target="_blank" rel="noopener">See Pro plans</a>');
				return;
			}

			setMessage(button, errorText(error, 'Something went wrong. Please try again.'));
		}).then(function () {
			button.disabled = false;
		});
	}

	document.addEventListener('click', function (event) {
		var button = event.target.closest && event.target.closest('.wl-alt-generate');

		if (button) {
			event.preventDefault();
			generate(button);
		}
	});
})();
