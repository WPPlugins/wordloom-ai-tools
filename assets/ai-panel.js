(function (wp) {
	'use strict';

	if (!wp || !wp.plugins || !wp.element) {
		return;
	}

	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var registerPlugin = wp.plugins.registerPlugin;
	var editPost = wp.editPost || wp.editor || {};
	var PluginSidebar = editPost.PluginSidebar;
	var PanelBody = wp.components.PanelBody;
	var Button = wp.components.Button;
	var SelectControl = wp.components.SelectControl;
	var TextareaControl = wp.components.TextareaControl;
	var Notice = wp.components.Notice;
	var Spinner = wp.components.Spinner;
	var select = wp.data.select;
	var dispatch = wp.data.dispatch;

	if (!PluginSidebar) {
		return;
	}

	var languages = [
		{ label: 'English', value: 'English' },
		{ label: '简体中文', value: 'Simplified Chinese' },
		{ label: '繁體中文', value: 'Traditional Chinese' },
		{ label: '日本語', value: 'Japanese' },
		{ label: 'Español', value: 'Spanish' },
		{ label: 'Français', value: 'French' },
		{ label: 'Deutsch', value: 'German' },
		{ label: 'Português', value: 'Portuguese' },
		{ label: '한국어', value: 'Korean' }
	];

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

	function limitCopy(code) {
		if (code === 'free_ip_limit') {
			return {
				title: 'Free actions from this network are used up for today.',
				body: 'The free daily pool resets tomorrow. Pro gives this site its own monthly allowance, so you are never sharing the free pool again.'
			};
		}

		if (code === 'free_busy') {
			return {
				title: 'The free pool is full today.',
				body: 'Free slots reset tomorrow. Pro runs on your own allowance and stays available when the free pool is busy.'
			};
		}

		return {
			title: 'You have used all 10 free AI actions for ' + months[new Date().getMonth()] + '.',
			body: 'They reset on ' + resetLabel() + '. Pro keeps you writing now: 30, 80 or 200 actions a month, new articles with AI images, bulk refresh and the layout library.'
		};
	}

	function postPlainText() {
		var html = select('core/editor').getEditedPostContent();
		var div = document.createElement('div');
		div.innerHTML = html;
		return (div.textContent || '').replace(/ /g, ' ').trim();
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
				var safe = escapeHtml(paragraph.trim()).replace(/\n/g, '<br>');
				return '<!-- wp:paragraph --><p>' + safe + '</p><!-- /wp:paragraph -->';
			})
			.join('\n\n');
	}

	function copyText(text) {
		if (navigator.clipboard && navigator.clipboard.writeText) {
			return navigator.clipboard.writeText(text);
		}

		var area = document.createElement('textarea');
		area.value = text;
		document.body.appendChild(area);
		area.select();
		document.execCommand('copy');
		document.body.removeChild(area);
		return Promise.resolve();
	}

	function callAI(task, text, target) {
		return fetch(window.wordloomAIFree.endpoint, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({
				task: task,
				text: text,
				target: target || '',
				site: window.wordloomAIFree.site
			})
		}).then(function (response) {
			return response.json().then(function (data) {
				return { ok: response.ok, data: data };
			});
		});
	}

	function AIPanel() {
		var busyState = useState('');
		var busy = busyState[0];
		var setBusy = busyState[1];

		var errorState = useState('');
		var error = errorState[0];
		var setError = errorState[1];

		var resultState = useState(null);
		var result = resultState[0];
		var setResult = resultState[1];

		var taskState = useState('');
		var task = taskState[0];
		var setTask = taskState[1];

		var langState = useState('English');
		var lang = langState[0];
		var setLang = langState[1];

		var creditsState = useState(null);
		var credits = creditsState[0];
		var setCredits = creditsState[1];

		var limitState = useState('');
		var limit = limitState[0];
		var setLimit = limitState[1];

		function loadCredits() {
			fetch(window.wordloomAIFree.endpoint, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({
					task: 'balance',
					text: '',
						site: window.wordloomAIFree.site
				})
			}).then(function (response) {
				return response.json();
			}).then(function (data) {
				if (data && data.free) {
					setCredits(data.free);
					if (data.free.left > 0) {
						setLimit('');
					}
				}
			}).catch(function () {});
		}

		useEffect(loadCredits, []);

		function run(nextTask) {
			var text = postPlainText();

			if (text.length < 40) {
				setError('Write a little more text first.');
				return;
			}

			setBusy(nextTask);
			setError('');
			setLimit('');
			setResult(null);
			setTask(nextTask);

			callAI(nextTask, text, lang)
				.then(function (response) {
					setBusy('');

					if (!response.ok) {
						var code = response.data && response.data.code;

						if (response.data && response.data.free) {
							setCredits(response.data.free);
						}

						if (code === 'free_exhausted' || code === 'free_ip_limit' || code === 'free_busy') {
							setLimit(code);
							return;
						}

						setError((response.data && response.data.error) || 'The request failed.');
						return;
					}

					if (response.data && response.data.free) {
						setCredits(response.data.free);
					}

					if (nextTask === 'seo') {
						var parsed = null;
						try {
							parsed = JSON.parse(response.data.result);
						} catch (e) {
							parsed = null;
						}
						setResult(parsed || { title: '', description: response.data.result });
						return;
					}

					setResult({ text: response.data.result });
				})
				.catch(function () {
					setBusy('');
					setError('Network error. Please try again.');
				});
		}

		function replaceContent() {
			if (!result || !result.text) {
				return;
			}

			if (!window.confirm('Replace the post content with the AI version? The current version stays in revisions.')) {
				return;
			}

			dispatch('core/editor').editPost({ content: toBlocks(result.text) });
			setResult(null);
		}

		function insertContent() {
			if (!result || !result.text) {
				return;
			}

			var blocks = wp.blocks.parse(toBlocks(result.text));
			dispatch('core/block-editor').insertBlocks(blocks);
			setResult(null);
		}

		function useAsExcerpt() {
			if (!result || !result.text) {
				return;
			}

			dispatch('core/editor').editPost({ excerpt: result.text });
		}

		var children = [
			el(
				'p',
				{ key: 'intro', style: { marginTop: 0, color: '#6b6f76' } },
				'Free plan — no account needed. Content is sent only for this request.'
			)
		];

		if (credits) {
			var creditsLine;

			if (credits.left <= 0) {
				creditsLine = 'All ' + credits.allowance + ' free actions for ' + monthLabel(credits) + ' are used — resets ' + resetLabel() + '.';
			} else if (credits.left <= 3) {
				creditsLine = 'Only ' + credits.left + ' free action' + (credits.left === 1 ? '' : 's') + ' left this month — resets ' + resetLabel() + '.';
			} else {
				creditsLine = monthLabel(credits) + ': ' + credits.left + ' of ' + credits.allowance + ' free AI actions left.';
			}

			children.push(
				el(
					'p',
					{
						key: 'credits',
						style: {
							margin: '0 0 12px',
							fontSize: '12px',
							color: credits.left <= 3 ? '#b32d2e' : '#6b6f76'
						}
					},
					creditsLine
				)
			);
		}

		var activeLimit = limit === 'dismissed' ? '' : (limit || (credits && credits.left <= 0 ? 'free_exhausted' : ''));

		if (activeLimit) {
			var limitInfo = limitCopy(activeLimit);

			children.push(
				el(
					'div',
					{
						key: 'limit',
						style: {
							background: '#f6f7f7',
							border: '1px solid #dcdcde',
							borderRadius: '4px',
							padding: '12px',
							marginBottom: '12px'
						}
					},
					el('strong', { key: 'title', style: { display: 'block', marginBottom: '4px' } }, limitInfo.title),
					el('p', { key: 'body', style: { margin: '0 0 10px', fontSize: '12px', color: '#50575e' } }, limitInfo.body),
					el(
						'div',
						{ key: 'actions', style: { display: 'flex', flexWrap: 'wrap', gap: '8px', alignItems: 'center' } },
						el(
							Button,
							{ key: 'cta', variant: 'primary', href: window.wordloomAIFree.upgradeUrl, target: '_blank', rel: 'noopener' },
							'See Pro plans'
						),
						el(
							Button,
							{ key: 'later', variant: 'link', onClick: function () { setLimit('dismissed'); } },
							'Not now'
						)
					)
				)
			);
		}

		if (error) {
			children.push(
				el(
					Notice,
					{
						key: 'error',
						status: 'error',
						isDismissible: true,
						onRemove: function () { setError(''); }
					},
					error
				)
			);
		}

		children.push(
			el(
				'div',
				{ key: 'actions', style: { display: 'flex', flexWrap: 'wrap', gap: '8px', marginBottom: '12px' } },
				el(
					Button,
					{
						variant: 'primary',
						isBusy: busy === 'refresh',
						disabled: !!busy,
						onClick: function () { run('refresh'); }
					},
					'Refresh article'
				),
				el(
					Button,
					{
						variant: 'secondary',
						isBusy: busy === 'summary',
						disabled: !!busy,
						onClick: function () { run('summary'); }
					},
					'Write excerpt'
				),
				el(
					Button,
					{
						variant: 'secondary',
						isBusy: busy === 'seo',
						disabled: !!busy,
						onClick: function () { run('seo'); }
					},
					'SEO title'
				)
			)
		);

		children.push(
			el(SelectControl, {
				key: 'lang',
				label: 'Translate to',
				value: lang,
				options: languages,
				onChange: setLang
			})
		);

		children.push(
			el(
				Button,
				{
					key: 'translate',
					variant: 'secondary',
					isBusy: busy === 'translate',
					disabled: !!busy,
					onClick: function () { run('translate'); }
				},
				'Translate article'
			)
		);

		if (busy) {
			children.push(el('div', { key: 'spinner', style: { marginTop: '12px' } }, el(Spinner)));
		}

		if (result && task === 'seo') {
			children.push(
				el(
					'div',
					{ key: 'seo', style: { marginTop: '16px' } },
					el(TextareaControl, {
						label: 'Title (' + (result.title || '').length + '/60)',
						value: result.title || '',
						onChange: function (value) { setResult({ title: value, description: result.description }); },
						rows: 2
					}),
					el(TextareaControl, {
						label: 'Meta description (' + (result.description || '').length + '/155)',
						value: result.description || '',
						onChange: function (value) { setResult({ title: result.title, description: value }); },
						rows: 4
					}),
					el(
						Button,
						{
							variant: 'secondary',
							onClick: function () {
								copyText((result.title || '') + '\n\n' + (result.description || ''));
							}
						},
						'Copy both'
					)
				)
			);
		}

		if (result && result.text) {
			children.push(
				el(
					'div',
					{ key: 'result', style: { marginTop: '16px' } },
					el(TextareaControl, {
						label: task === 'translate' ? 'Translation' : 'AI result',
						value: result.text,
						onChange: function (value) { setResult({ text: value }); },
						rows: 10
					}),
					el(
						'div',
						{ style: { display: 'flex', flexWrap: 'wrap', gap: '8px', marginTop: '8px' } },
						task === 'refresh'
							? el(Button, { variant: 'primary', onClick: replaceContent }, 'Replace post content')
							: null,
						task === 'summary'
							? el(Button, { variant: 'primary', onClick: useAsExcerpt }, 'Use as excerpt')
							: null,
						task === 'translate'
							? el(Button, { variant: 'secondary', onClick: insertContent }, 'Insert at end')
							: null,
						el(
							Button,
							{ variant: 'link', onClick: function () { copyText(result.text); } },
							'Copy'
						)
					)
				)
			);
		}

		return el(
			PluginSidebar,
			{ name: 'wordloom-ai', title: 'Wordloom AI', icon: 'superhero' },
			el(PanelBody, { title: 'AI writing room', initialOpen: true }, children)
		);
	}

	registerPlugin('wordloom-ai-free', { render: AIPanel, icon: 'superhero' });
})(window.wp);
