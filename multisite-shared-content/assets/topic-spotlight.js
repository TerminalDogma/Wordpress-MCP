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
	let selection = fields.spotlight_image.value;
	let drag;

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
	}

	function refreshPreview() {
		form.querySelectorAll('[data-spotlight-source]').forEach(panel => {
			panel.hidden = panel.dataset.spotlightSource !== fields.source.value;
		});
		const topic = form.querySelector(`#spotlight-${fields.source.value} [data-msc-row-title]`);
		heading.textContent = fields.heading.value.trim() || topic?.textContent || 'Topic Spotlight';
		intro.textContent = fields.intro.value.trim();
		cover.style.setProperty('--spot-bg', fields.background.value);
		cover.style.setProperty('--spot-text', fields.text_color.value);
		refreshCrop();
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

	form.addEventListener('input', () => {
		refreshPreview();
		checkContrast();
	});
	form.addEventListener('msc:editorial-pick', () => setTimeout(refreshPreview, 0));
	form.addEventListener('click', event => {
		if (event.target.closest('[data-spotlight-reset]')) resetCrop();
		if (event.target.closest('[data-msc-remove]')) setTimeout(refreshPreview, 0);
	});
	form.addEventListener('submit', event => {
		if (checkContrast()) return;
		event.preventDefault();
		fields.text_color.focus();
	});
	fields.spotlight_image.addEventListener('change', () => {
		const original = form.querySelector('.msc-media-previews .msc-media-card a');
		crop.hidden = !original;
		controls.hidden = !original;
		if (original) image.src = original.href;
		else image.removeAttribute('src');
		if (selection !== fields.spotlight_image.value) resetCrop();
		selection = fields.spotlight_image.value;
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
	});
	crop.addEventListener('lostpointercapture', () => { drag = null; });
	checkContrast();
	refreshPreview();
});
