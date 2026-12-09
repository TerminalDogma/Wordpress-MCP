document.addEventListener('DOMContentLoaded', () => {
	const form = document.querySelector('[data-msc-spotlight]');
	if (!form) return;

	const fields = form.elements;
	const cover = form.querySelector('[data-spotlight-cover]');
	const crop = form.querySelector('[data-spotlight-crop]');
	const image = crop.querySelector('img');
	const controls = form.querySelector('[data-spotlight-adjustments]');
	const heading = form.querySelector('[data-spotlight-heading]');
	const intro = form.querySelector('[data-spotlight-intro]');
	const contrastMessage = form.querySelector('[data-spotlight-contrast]');
	const dialog = form.closest('[data-home-spotlight-dialog]');
	const mediaPreviews = form.querySelector('.msc-media-previews');
	const previewDevice = form.querySelector('[data-spotlight-preview-device]');
	const previewStatus = form.querySelector('[data-spotlight-preview-status]');
	const previewStage = form.querySelector('[data-spotlight-preview-stage]');
	const previewFrame = form.querySelector('[data-spotlight-preview-frame]');
	const storyPicker = form.querySelector('[data-spotlight-story-picker]');
	const storyList = form.querySelector('#spotlight-stories');
	let selection = fields.spotlight_image.value;
	let drag;
	let session;
	let mediaFrame;
	let previewTimer, previewRequest, previewKey, viewport, frameObserver, resizeHandle;

	const chosen = type => form.querySelector(`#spotlight-${type} [data-msc-row]`);
	const chosenLabel = type => chosen(type)?.querySelector('[data-msc-row-title]').textContent || '';

	function refreshCrop() {
		cover.style.setProperty('--spot-x', `${fields.crop_x.value}%`);
		cover.style.setProperty('--spot-y', `${fields.crop_y.value}%`);
		cover.style.setProperty('--spot-zoom', Number(fields.crop_zoom.value) / 100);
		cover.style.setProperty('--spot-ratio', fields.crop_shape.value);
	}

	function resetCrop() {
		fields.crop_x.value = 50;
		fields.crop_y.value = 50;
		fields.crop_zoom.value = 100;
		refreshCrop();
		queueHomepagePreview();
	}

	function refreshPreview() {
		form.querySelectorAll('[data-spotlight-source]').forEach(panel => {
			panel.hidden = panel.dataset.spotlightSource !== fields.source.value;
		});
		if (storyPicker) storyPicker.hidden = fields.story_mode.value !== 'manual';
		heading.textContent = fields.heading.value.trim() || chosenLabel(fields.source.value) || 'Topic Spotlight';
		intro.textContent = fields.intro.value.trim();
		cover.style.setProperty('--spot-bg', fields.background.value);
		cover.style.setProperty('--spot-text', fields.text_color.value);
		refreshCrop();
		if (session) queueHomepagePreview();
	}

	function readSettings() {
		const topicId = type => Number(chosen(type)?.querySelector('input[type="hidden"]').value) || 0;
		const ref = JSON.parse(fields.spotlight_image.value || '[]');
		return {
			source: fields.source.value, tag: topicId('tag'), title: topicId('title'), heading: fields.heading.value.trim(),
			intro: fields.intro.value.trim(), background: fields.background.value, text: fields.text_color.value,
			image: Number(ref.attachment_id) || 0, x: fields.crop_x.valueAsNumber, y: fields.crop_y.valueAsNumber,
			zoom: fields.crop_zoom.valueAsNumber, shape: fields.crop_shape.value,
			story_mode: fields.story_mode?.value || 'auto',
			stories: Array.from(form.querySelectorAll('#spotlight-stories input[name="spotlight_stories[]"]'), input => Number(input.value)),
		};
	}

	function luminance(color) {
		const rgb = color.slice(1).match(/.{2}/g).map(hex => {
			const value = parseInt(hex, 16) / 255;
			return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
		});
		return rgb[0] * 0.2126 + rgb[1] * 0.7152 + rgb[2] * 0.0722;
	}

	function checkContrast() {
		const colors = [luminance(fields.background.value), luminance(fields.text_color.value)];
		const valid = (Math.max(...colors) + 0.05) / (Math.min(...colors) + 0.05) >= 4.5;
		const message = valid ? '' : 'Choose text and background colors with stronger contrast.';
		if (contrastMessage.textContent !== message) contrastMessage.textContent = message;
		return valid;
	}

	function showImage(url) {
		crop.hidden = !url;
		controls.hidden = !url;
		if (url) image.src = url;
		else image.removeAttribute('src');
	}

	function populateChoice(type, id, title) {
		const list = form.querySelector(`#spotlight-${type}`);
		list.replaceChildren();
		if (!id) return;
		const row = document.createElement('li');
		row.className = 'msc-editorial-row';
		row.dataset.mscRow = '';
		const value = document.createElement('input');
		value.type = 'hidden';
		value.name = `spotlight_${type}`;
		value.value = id;
		const label = document.createElement('span');
		label.className = 'msc-editorial-row-title';
		label.dataset.mscRowTitle = '';
		label.textContent = title;
		const remove = document.createElement('button');
		remove.type = 'button';
		remove.className = 'button';
		remove.dataset.mscRemove = '';
		remove.textContent = 'Remove';
		row.append(value, label, remove);
		list.append(row);
	}

	function loadModel(model) {
		form.reset();
		form.querySelectorAll('[data-msc-picker] input[type="search"], .msc-image-query').forEach(input => {
			input.value = '';
			input.dispatchEvent(new Event('input', {bubbles: true}));
		});
		const web = form.querySelector('.msc-web-image');
		if (web) {
			delete web.dataset.queryEdited;
			web.open = false;
			web.querySelector('.msc-image-search-results').hidden = true;
			web.querySelector('.msc-image-result-grid').replaceChildren();
			web.querySelector('.msc-image-import-status').textContent = '';
		}
		const settings = model.settings;
		for (const name of ['source', 'heading', 'intro', 'background']) fields[name].value = settings[name];
		fields.text_color.value = settings.text;
		for (const field of ['x', 'y', 'zoom', 'shape']) fields[`crop_${field}`].value = settings[field];
		populateChoice('tag', settings.tag, model.tagLabel);
		populateChoice('title', settings.title, model.titleLabel);
		if (storyList) {
			fields.story_mode.value = settings.story_mode || 'auto';
			// Rows use the shared editorial picker's server markup or its rendered selection from Apply.
			storyList.innerHTML = model.storyRows || '';
		}
		fields.spotlight_image.value = settings.image
			? JSON.stringify({site_id: Number(window.mscMediaSite), attachment_id: settings.image}) : '[]';
		selection = fields.spotlight_image.value;
		// The model's markup comes from Media::previews or the same media component's rendered selection.
		mediaPreviews.innerHTML = model.imagePreview;
		showImage(model.imageUrl);
	}

	function resizeHomepagePreview() {
		const doc = previewFrame.contentDocument;
		if (!session || !viewport || !doc?.body || !previewStage.clientWidth) return;
		const content = doc.querySelector('[data-spotlight-preview-content]') || doc.body;
		const rect = content.getBoundingClientRect();
		const height = Math.ceil(rect.top + Math.max(rect.height, content.scrollHeight));
		const scale = Math.min(1, previewStage.clientWidth / viewport);
		previewFrame.style.width = `${viewport}px`;
		previewFrame.style.height = `${height}px`;
		previewFrame.style.left = `${Math.max(0, (previewStage.clientWidth - viewport * scale) / 2)}px`;
		previewFrame.style.transform = `scale(${scale})`;
		previewStage.style.height = `${Math.ceil(height * scale)}px`;
	}

	function schedulePreviewResize() {
		cancelAnimationFrame(resizeHandle);
		resizeHandle = requestAnimationFrame(resizeHomepagePreview);
	}

	function queueHomepagePreview(force = false) {
		if (!session?.context.preview || !previewFrame) return;
		const {key: spotlightKey, preview, row, column} = session.context;
		const data = new URLSearchParams({
			action: 'msc_spotlight_preview', _ajax_nonce: preview.nonce, settings: JSON.stringify(readSettings()),
			key: spotlightKey, device: previewDevice.value, row: JSON.stringify(row), column,
		});
		const key = data.toString();
		if (!force && key === previewKey) return;
		previewKey = key;
		clearTimeout(previewTimer);
		previewRequest?.abort();
		previewRequest = null;
		previewStatus.textContent = 'Updating preview…';
		previewStage.setAttribute('aria-busy', 'true');
		previewTimer = setTimeout(async () => {
			const request = new AbortController();
			previewRequest = request;
			try {
				const response = await fetch(preview.url, {
					method: 'POST', credentials: 'same-origin', signal: request.signal, body: data,
				});
				const result = await response.json();
				if (request !== previewRequest || !session) return;
				const size = Number(result.data?.viewport);
				if (!response.ok || !result.success || typeof result.data?.html !== 'string' || ![390, 1440].includes(size)) {
					previewStatus.textContent = typeof result.data?.message === 'string'
						? result.data.message : 'Preview unavailable. Retry to refresh it.';
					return;
				}
				viewport = size;
				previewFrame.style.width = `${viewport}px`;
				previewFrame.srcdoc = result.data.html;
				previewFrame.hidden = false;
				previewStatus.textContent = '';
			} catch (error) {
				if (request === previewRequest) previewStatus.textContent = 'Preview unavailable. Retry to refresh it.';
			} finally {
				if (request === previewRequest) previewStage.removeAttribute('aria-busy');
			}
		}, force ? 0 : 250);
	}

	function importingImage() {
		return [...form.querySelectorAll('.msc-import-search-image, .msc-import-image-url')]
			.some(button => button.disabled && button.textContent === 'Importing…');
	}

	function reportPendingImport() {
		previewStatus.textContent = 'Wait for the image import to finish.';
	}

	form.addEventListener('input', () => {
		refreshPreview();
		checkContrast();
	});
	form.addEventListener('msc:editorial-pick', () => setTimeout(refreshPreview, 0));
	if (storyList) {
		// The shared picker mutates the list for selection, keyboard moves, drag and removal.
		new MutationObserver(refreshPreview).observe(storyList, {childList: true});
	}
	form.addEventListener('click', event => {
		if (dialog && event.target.closest('.msc-choose-media, .msc-import-search-image, .msc-import-image-url') && importingImage()) {
			event.preventDefault();
			event.stopPropagation();
			reportPendingImport();
			return;
		}
		if (event.target.closest('[data-spotlight-reset]')) resetCrop();
		if (event.target.closest('[data-msc-remove]')) setTimeout(refreshPreview, 0);
	});
	form.addEventListener('msc:media-frame', event => {
		const picker = event.detail;
		const button = event.target.querySelector('.msc-choose-media');
		mediaFrame = picker;
		picker.once('open', () => { form.inert = true; });
		picker.once('close', () => {
			form.inert = false;
			mediaFrame = null;
			button?.focus();
		});
	});
	form.addEventListener('submit', event => {
		if (!checkContrast()) {
			event.preventDefault();
			fields.text_color.focus();
			return;
		}
		if (!session) return;
		event.preventDefault();
		if (importingImage()) { reportPendingImport(); return; }
		session.result = {
			settings: readSettings(), tagLabel: chosenLabel('tag'), titleLabel: chosenLabel('title'),
			imageUrl: image.getAttribute('src') || '', imagePreview: mediaPreviews.innerHTML,
			storyRows: storyList?.innerHTML || '',
		};
		dialog.close();
	});
	fields.spotlight_image.addEventListener('change', () => {
		const original = mediaPreviews.querySelector('.msc-media-card a');
		showImage(original?.href);
		if (selection !== fields.spotlight_image.value) resetCrop();
		selection = fields.spotlight_image.value;
		refreshPreview();
	});

	crop.addEventListener('pointerdown', event => {
		if (event.button !== 0 || !image.naturalWidth) return;
		const {width, height} = crop.getBoundingClientRect();
		const scale = Math.max(width / image.naturalWidth, height / image.naturalHeight) * Number(fields.crop_zoom.value) / 100;
		// Panning moves through the actual excess image pixels at this zoom, not the size of the frame.
		drag = {
			pointer: event.pointerId, x: event.clientX, y: event.clientY,
			startX: Number(fields.crop_x.value), startY: Number(fields.crop_y.value),
			panX: scale * image.naturalWidth - width, panY: scale * image.naturalHeight - height,
		};
		crop.setPointerCapture(event.pointerId);
	});
	crop.addEventListener('pointermove', event => {
		if (drag?.pointer !== event.pointerId) return;
		const position = (start, shift, span) => Math.round(Math.max(0, Math.min(100, start - shift * 100 / span)));
		if (drag.panX > 1) fields.crop_x.value = position(drag.startX, event.clientX - drag.x, drag.panX);
		if (drag.panY > 1) fields.crop_y.value = position(drag.startY, event.clientY - drag.y, drag.panY);
		refreshCrop();
		queueHomepagePreview();
	});
	crop.addEventListener('lostpointercapture', () => { drag = null; });
	if (dialog) {
		// Let WordPress handle Escape without letting the browser cancel the enclosing editor as well.
		dialog.addEventListener('keydown', event => {
			if (event.key === 'Escape' && mediaFrame?.modal.el.contains(event.target)) event.preventDefault();
		}, {capture: true});
		dialog.querySelector('[data-home-spotlight-close]').addEventListener('click', () => {
			if (importingImage()) reportPendingImport();
			else dialog.close();
		});
		dialog.addEventListener('cancel', event => {
			if (mediaFrame) {
				event.preventDefault();
				mediaFrame.close();
			} else if (importingImage()) {
				event.preventDefault();
				reportPendingImport();
			}
		});
		dialog.addEventListener('close', () => {
			clearTimeout(previewTimer);
			previewRequest?.abort();
			previewRequest = null;
			previewKey = null;
			viewport = null;
			frameObserver?.disconnect();
			cancelAnimationFrame(resizeHandle);
			if (previewFrame) previewFrame.removeAttribute('srcdoc');
			const completed = session;
			session = null;
			if (completed?.result) completed.onApply(completed.result);
			else completed?.onCancel();
		});
		if (previewFrame) {
			previewFrame.hidden = true;
			previewFrame.tabIndex = -1;
			previewDevice.addEventListener('change', () => queueHomepagePreview());
			form.querySelector('[data-spotlight-preview-refresh]').addEventListener('click', () => queueHomepagePreview(true));
			new ResizeObserver(schedulePreviewResize).observe(previewStage);
			previewFrame.addEventListener('load', () => {
				frameObserver?.disconnect();
				const doc = previewFrame.contentDocument;
				if (!session || !viewport || !doc?.body) return;
				frameObserver = new ResizeObserver(schedulePreviewResize);
				frameObserver.observe(doc.querySelector('[data-spotlight-preview-content]') || doc.body);
				resizeHomepagePreview();
			});
		}
		window.mscSpotlightEditor = {
			open(model, context, onApply, onCancel) {
				if (session) return;
				loadModel(model);
				session = {context, onApply, onCancel};
				if (previewFrame) {
					previewFrame.hidden = true;
					previewStage.style.height = '';
				}
				dialog.showModal();
				fields.source.focus();
				checkContrast();
				refreshPreview();
			},
		};
	}
	checkContrast();
	refreshPreview();
});
