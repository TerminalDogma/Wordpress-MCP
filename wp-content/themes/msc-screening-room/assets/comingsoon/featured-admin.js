(() => {
	const form = document.querySelector('#msc-featured-form');
	if (!form) return;

	const slots = [...form.querySelectorAll('.msc-featured-slot')];
	const stories = JSON.parse(form.dataset.stories);
	const {section, noun, items} = form.dataset;
	const pickerTitle = form.querySelector('[data-picker-title]');
	const pickerHint = form.querySelector('[data-picker-hint]');
	const pickerFields = form.querySelector('[data-picker-fields]');
	const searchInput = form.querySelector('#msc-featured-search');
	const searchStatus = form.querySelector('[data-search-status]');
	const resultsList = form.querySelector('[data-results]');
	const announcement = form.querySelector('[data-announcement]');
	let active = null;
	let moving = null;
	let dragging = null;
	let dropTarget = null;
	let searchTimer;
	let request;

	function render() {
		form.querySelector('[data-filled]').textContent = `${stories.filter(Boolean).length} of ${slots.length} filled`;

		slots.forEach((slot, index) => {
			const story = stories[index];
			const position = index + 1;
			const card = slot.querySelector('[data-pick]');
			const image = card.querySelector('img');
			const title = card.querySelector('[data-title]');
			const move = slot.querySelector('[data-move]');
			const imageUrl = story?.image || '';

			slot.querySelector('input').value = story?.id || 0;
			card.classList.toggle('has-story', Boolean(story));
			card.draggable = Boolean(story);
			card.setAttribute('aria-pressed', String(active === index && moving === null));
			card.setAttribute('aria-label', moving === null
				? `Position ${position}: ${story ? story.title + '. Change ' + noun : 'Add ' + noun}`
				: `Move ${noun} to position ${position}`);
			if (imageUrl !== (image.getAttribute('src') || '')) {
				if (imageUrl) image.src = imageUrl;
				else image.removeAttribute('src');
			}
			image.hidden = !imageUrl;
			title.textContent = story?.title || '';
			title.hidden = !story;
			card.querySelector('.msc-featured-add').hidden = Boolean(story);
			slot.querySelector('[data-actions]').hidden = !story;

			move.textContent = moving === index ? 'Cancel move' : 'Move';
			move.setAttribute('aria-label', `${move.textContent} for position ${position}`);
			slot.querySelector('[data-remove]').setAttribute('aria-label', `Remove ${noun} from position ${position}`);
		});

		pickerFields.hidden = active === null || moving !== null;
		pickerHint.hidden = !pickerFields.hidden;
		pickerTitle.textContent = moving !== null ? 'Choose a destination' : active === null ? 'Choose a ' + noun : `Choose a ${noun} for position ${active + 1}`;
		pickerHint.textContent = moving === null ? `Select a position to search published ${items}.` : `Select another position to move the ${noun} from position ${moving + 1}.`;
	}

	function choose(index) {
		if (moving !== null) {
			swap(moving, index);
			return;
		}
		active = index;
		render();
		searchInput.value = '';
		searchInput.focus();
		queueSearch(0);
	}

	function swap(from, to) {
		moving = null;
		[stories[from], stories[to]] = [stories[to], stories[from]];
		render();
		activeResultStates();
		if (from !== to) announcement.textContent = `${stories[to].title} moved to position ${to + 1}.`;
		slots[to].querySelector('[data-pick]').focus();
	}

	function activeResultStates() {
		resultsList.querySelectorAll('button').forEach(button => {
			const position = stories.findIndex(story => story?.id === Number(button.dataset.id));
			button.disabled = position !== -1;
			button.querySelector('small').textContent = position === -1 ? '' : `In position ${position + 1}`;
		});
	}

	function renderResults(results) {
		resultsList.replaceChildren();
		results.forEach(story => {
			const item = document.createElement('li');
			const button = document.createElement('button');
			const thumb = document.createElement('span');
			const title = document.createElement('span');
			const label = document.createElement('small');

			button.type = 'button';
			button.className = 'msc-featured-result';
			button.dataset.id = story.id;
			thumb.className = 'msc-featured-result-art';
			thumb.setAttribute('aria-hidden', 'true');
			if (story.image) {
				const image = document.createElement('img');
				image.src = story.image;
				image.alt = '';
				image.loading = 'lazy';
				thumb.append(image);
			} else {
				thumb.classList.add('dashicons', 'dashicons-format-image');
			}
			title.textContent = story.title;
			title.append(label);
			button.append(thumb, title);
			button.addEventListener('click', () => {
				stories[active] = story;
				render();
				activeResultStates();
				announcement.textContent = `${story.title} added to position ${active + 1}.`;
				slots[active].querySelector('[data-pick]').focus();
			});
			item.append(button);
			resultsList.append(item);
		});
		activeResultStates();
	}

	function queueSearch(delay) {
		clearTimeout(searchTimer);
		request?.abort();
		resultsList.replaceChildren();
		searchStatus.textContent = 'Searching…';
		searchTimer = setTimeout(async () => {
			const controller = new AbortController();
			request = controller;
			const url = new URL(form.dataset.searchUrl);
			const term = searchInput.value.trim();
			url.search = new URLSearchParams({
				action: 'msc_cs_d_search_featured',
				section,
				_ajax_nonce: form.dataset.searchNonce,
				term,
			});
			try {
				const response = await fetch(url, { signal: controller.signal });
				if (!response.ok) throw new Error('Search failed.');
				const result = await response.json();
				if (controller.signal.aborted) return;
				renderResults(result.data);
				searchStatus.textContent = result.data.length ? (term ? 'Search results' : `Recent ${items}`) : `No ${items} found.`;
			} catch (error) {
				if (!controller.signal.aborted) searchStatus.textContent = `Could not load ${items}. Edit your search to try again.`;
			}
		}, delay);
	}

	function markDropTarget(slot) {
		dropTarget?.classList.remove('is-drop-target');
		dropTarget = slot;
		dropTarget?.classList.add('is-drop-target');
	}

	slots.forEach((slot, index) => {
		const card = slot.querySelector('[data-pick]');
		card.addEventListener('click', () => choose(index));
		slot.querySelector('[data-move]').addEventListener('click', () => {
			moving = moving === index ? null : index;
			render();
			if (moving !== null) {
				announcement.textContent = `Select a destination position to move this ${noun}.`;
				slots[(index + 1) % slots.length].querySelector('[data-pick]').focus();
			}
		});
		slot.querySelector('[data-remove]').addEventListener('click', () => {
			if (moving === index) moving = null;
			stories[index] = null;
			render();
			activeResultStates();
			announcement.textContent = `Position ${index + 1} cleared.`;
			card.focus();
		});
		card.addEventListener('dragstart', event => {
			if (!stories[index]) return;
			dragging = index;
			event.dataTransfer.effectAllowed = 'move';
			event.dataTransfer.setData('text/plain', String(index));
		});
		slot.addEventListener('dragover', event => {
			if (dragging === null || dragging === index) return;
			event.preventDefault();
			event.dataTransfer.dropEffect = 'move';
			if (dropTarget !== slot) markDropTarget(slot);
		});
		slot.addEventListener('drop', event => {
			if (dragging === null) return;
			event.preventDefault();
			swap(dragging, index);
			dragging = null;
			markDropTarget(null);
		});
		card.addEventListener('dragend', () => {
			dragging = null;
			markDropTarget(null);
		});
	});

	searchInput.addEventListener('input', () => queueSearch(230));
	searchInput.addEventListener('keydown', event => {
		if (event.key === 'Enter') {
			event.preventDefault();
			queueSearch(0);
		}
	});
	form.addEventListener('keydown', event => {
		if (event.key !== 'Escape' || moving === null) return;
		const source = moving;
		moving = null;
		render();
		slots[source].querySelector('[data-move]').focus();
	});
	render();
	form.hidden = false;
})();
