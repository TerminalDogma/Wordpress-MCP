document.addEventListener('DOMContentLoaded', () => {
	const board = document.querySelector('[data-msc-home-board]');
	if (!board) return;

	// These two arrays share row indexes. Widths belong to the slots, so swapping sections leaves the proportions alone.
	const {
		rows, widths, sections, labels, optional, maxColumns, maxRows, minWidth,
		spotlights = {}, spotlightDefaults, spotlightPreview,
	} = JSON.parse(board.dataset.mscHomeBoard);
	const canvas = board.querySelector('[data-home-canvas]');
	const addRow = board.querySelector('[data-home-add-row]');
	const status = board.querySelector('[data-home-status]');
	const moveNotice = board.querySelector('[data-home-move-notice]');
	const dialog = board.querySelector('[data-home-dialog]');
	const library = board.querySelector('[data-home-library]');
	const form = board.closest('form');
	const save = form.querySelector('[value="save"]');
	const spotlightField = form.elements.msc_home_spotlights;
	const widthPresets = {
		2: [[75, 25], [25, 75], [67, 33], [33, 67], [60, 40], [40, 60]],
		3: [[50, 25, 25], [25, 50, 25], [25, 25, 50]],
		4: [[40, 20, 20, 20], [20, 40, 20, 20], [20, 20, 40, 20], [20, 20, 20, 40]],
	};
	// Keep the custom editor open when its values match a preset or the entire row moves.
	const customRows = new WeakSet();
	let moving, dragging, destination;

	const element = (tag, className, text = '') => {
		const node = document.createElement(tag);
		node.className = className;
		if (text) node.textContent = text;
		return node;
	};
	const button = (text, action, label = text, className = 'button') => {
		const node = element('button', className, text);
		node.type = 'button';
		node.dataset.homeAction = action;
		node.setAttribute('aria-label', label);
		return node;
	};
	const location = ({row, column}) => `row ${row + 1}, column ${column + 1}`;
	const sameSlot = (first, second) => first.row === second.row && first.column === second.column;
	const valueAt = ({row, column}) => rows[row][column];
	const slotAt = slot => ({row: Number(slot.dataset.row), column: Number(slot.dataset.column)});
	const focusSlot = ({row, column}) => {
		(canvas.querySelector(`[data-row="${row}"][data-column="${column}"] button`) || addRow).focus();
	};
	const validWidths = (values, count) => !values || (
		values.length === count && values.every(value => Number.isInteger(value) && value >= minWidth) &&
		values.reduce((total, value) => total + value, 0) === 100
	);
	const equalWidths = count => {
		const base = Math.floor(100 / count);
		return Array.from({length: count}, (_, index) => base + (index < 100 % count ? 1 : 0));
	};
	const formatPreset = values => values.join(' / ');
	const hasSpotlight = key => Object.hasOwn(spotlights, key);
	const spotlightLabel = model => model.settings.heading.trim() ||
		(model.settings.source === 'title' ? model.titleLabel : model.tagLabel) || 'Topic Spotlight';
	Object.entries(spotlights).forEach(([key, model]) => { labels[key] = spotlightLabel(model); });

	function syncWidths() {
		// Update the preview in place so typing a percentage keeps focus and the current input value.
		form.elements.msc_home_rows.value = JSON.stringify(rows);
		form.elements.msc_home_widths.value = JSON.stringify(widths);
		if (spotlightField) {
			spotlightField.value = JSON.stringify(Object.fromEntries(
				Object.entries(spotlights).map(([key, model]) => [key, model.settings]),
			));
		}
		save.disabled = false;
		canvas.querySelectorAll('[data-home-row]').forEach(group => {
			const row = Number(group.dataset.homeRow);
			const values = widths[row];
			const valid = validWidths(values, rows[row].length);
			const slots = group.querySelector('.msc-home-slots');
			const error = group.querySelector('[data-home-width-error]');
			slots.style.setProperty('--column-tracks', valid && values ? values.map(value => `minmax(0, ${value}fr)`).join(' ') : '');
			group.querySelectorAll('[data-home-width-badge]').forEach((badge, index) => {
				badge.textContent = valid && values ? `${values[index]}%` : '';
			});
			if (error) {
				const message = valid ? '' : `Enter whole percentages of at least ${minWidth}% that add up to 100%.`;
				if (error.textContent !== message) error.textContent = message;
			}
			if (!valid) save.disabled = true;
		});
	}

	function widthPicker(row, columns) {
		const picker = element('div', 'msc-home-width-picker');
		const label = element('label', '', 'Desktop widths');
		const select = element('select', '');
		select.id = `msc-home-widths-${row}`;
		select.dataset.homeWidths = '';
		label.htmlFor = select.id;
		const presets = widthPresets[columns.length];
		const current = widths[row];
		const selectedPreset = current && presets.some(preset => formatPreset(preset) === formatPreset(current));
		if (current && !selectedPreset) customRows.add(columns);
		const addOption = (value, title) => {
			const option = element('option', '', title);
			option.value = value;
			select.append(option);
		};
		addOption('equal', 'Equal widths');
		presets.forEach(preset => addOption(formatPreset(preset), preset.map(value => `${value}%`).join(' / ')));
		addOption('custom', 'Custom percentages');
		select.value = customRows.has(columns) ? 'custom' : current ? formatPreset(current) : 'equal';
		picker.append(label, select);
		return picker;
	}

	function render() {
		// Rebuild after structural changes. The action that triggered the rebuild restores focus to the relevant control.
		addRow.disabled = rows.length >= maxRows;
		board.classList.toggle('is-moving', Boolean(moving));
		moveNotice.hidden = !moving;
		if (moving) moveNotice.querySelector('[data-home-moving]').textContent = `Moving ${labels[valueAt(moving)]}. Choose a destination column.`;
		canvas.replaceChildren();
		rows.forEach((columns, row) => {
			const group = element('section', 'msc-home-row');
			group.setAttribute('aria-labelledby', `msc-home-row-${row}`);
			group.dataset.homeRow = row;
			const bar = element('div', 'msc-home-row-bar');
			const heading = element('h2', 'msc-home-row-title', `Row ${row + 1}`);
			heading.id = `msc-home-row-${row}`;
			bar.append(heading);
			const presets = element('div', 'msc-home-presets');
			presets.setAttribute('role', 'group');
			presets.setAttribute('aria-label', 'Columns');
			for (let count = 1; count <= maxColumns; count++) {
				const preset = button(String(count), 'columns', count === 1 ? '1 column' : `${count} columns`);
				preset.dataset.columns = count;
				preset.setAttribute('aria-pressed', String(count === columns.length));
				preset.disabled = columns.slice(count).some(Boolean);
				if (preset.disabled) preset.title = 'Move or remove sections from the extra columns first.';
				const glyph = element('span', 'msc-home-preset-icon');
				glyph.style.setProperty('--cells', count);
				glyph.setAttribute('aria-hidden', 'true');
				for (let cell = 0; cell < count; cell++) glyph.append(element('i', ''));
				preset.prepend(glyph);
				presets.append(preset);
			}
			bar.append(presets);
			if (columns.length > 1) bar.append(widthPicker(row, columns));
			const rowActions = element('div', 'msc-home-row-actions');
			const up = button('Up', 'row-up', `Move row ${row + 1} up`);
			const down = button('Down', 'row-down', `Move row ${row + 1} down`);
			up.disabled = row === 0;
			down.disabled = row === rows.length - 1;
			rowActions.append(up, down, button('Remove row', 'remove-row', `Remove row ${row + 1}`));
			bar.append(rowActions);
			group.append(bar);
			if (customRows.has(columns)) {
				const inputs = element('div', 'msc-home-width-inputs');
				columns.forEach((_, column) => {
					const label = element('label', '', `Column ${column + 1} width (%)`);
					const field = element('input', '');
					field.type = 'number';
					field.min = minWidth;
					field.max = 100 - minWidth * (columns.length - 1);
					field.step = 1;
					field.value = Number.isFinite(widths[row][column]) ? widths[row][column] : '';
					field.dataset.homeWidth = column;
					label.append(field);
					inputs.append(label);
				});
				const error = element('p', 'msc-home-width-error');
				error.dataset.homeWidthError = '';
				error.setAttribute('role', 'status');
				group.append(inputs, error);
			}

			const slots = element('div', 'msc-home-slots');
			slots.style.setProperty('--columns', columns.length);
			columns.forEach((key, column) => {
				const position = {row, column};
				const slot = element('div', `msc-home-slot${key ? '' : ' is-empty'}`);
				slot.dataset.row = row;
				slot.dataset.column = column;
				const caption = element('div', 'msc-home-slot-caption', `Column ${column + 1}`);
				const badge = element('span', 'msc-home-width-badge');
				badge.dataset.homeWidthBadge = '';
				caption.append(badge);
				slot.append(caption);
				if (moving) {
					const source = sameSlot(moving, position);
					const action = source ? 'Cancel move' : key ? 'Swap here' : 'Move here';
					slot.append(element('strong', 'msc-home-card-title', key ? labels[key] : 'Empty column'));
					slot.append(button(action, 'place', `${action} in ${location(position)}`));
				} else if (key) {
					caption.draggable = true;
					caption.dataset.homeGrip = '';
					caption.append(element('span', 'dashicons dashicons-menu'));
					if (key.startsWith('coverage:')) slot.append(element('span', 'msc-home-card-kind', 'Coverage timeline'));
					slot.append(element('strong', 'msc-home-card-title', labels[key]));
					const actions = element('div', 'msc-home-slot-actions');
					if (hasSpotlight(key)) {
						actions.append(button('Configure', 'configure-spotlight', `Configure ${labels[key]} spotlight`));
					}
					actions.append(button('Move', 'move', `Move ${labels[key]}`), button('Remove', 'remove', `Remove ${labels[key]}`, 'button-link button-link-delete'));
					slot.append(actions);
				} else {
					slot.append(button('+ Add section', 'choose', `Add section to ${location(position)}`, 'msc-home-add-slot'));
				}
				slots.append(slot);
			});
			group.append(slots);
			canvas.append(group);
		});
		if (!rows.length) canvas.append(element('p', 'msc-home-empty', 'Add a row to start building this homepage.'));
		syncWidths();
	}

	function exchange(source, target) {
		const key = valueAt(source);
		const swapped = valueAt(target);
		[rows[source.row][source.column], rows[target.row][target.column]] = [swapped, key];
		moving = null;
		render();
		focusSlot(target);
		status.textContent = `${labels[key]} moved to ${location(target)}.`;
	}

	function placeSection(key, title) {
		if (!destination || rows.flat().includes(key)) return false;
		if (key.startsWith('coverage:') && rows.flat().filter(value => value.startsWith('coverage:')).length >= 4) return false;
		const target = destination;
		destination = null;
		labels[key] = title;
		rows[target.row][target.column] = key;
		dialog.close();
		render();
		focusSlot(target);
		status.textContent = `${title} added to ${location(target)}.`;
		return true;
	}

	function spotlightPosition(key) {
		const row = rows.findIndex(columns => columns.includes(key));
		return row === -1 ? null : {row, column: rows[row].indexOf(key)};
	}

	function spotlightContext(key, position) {
		if (!position) return {key, preview: spotlightPreview, row: [], column: 0};
		const columns = rows[position.row];
		const weights = validWidths(widths[position.row], columns.length) ? widths[position.row] : null;
		const row = columns.map((section, index) => ({
			key: section, weight: weights?.[index] ?? 1,
			settings: index !== position.column && hasSpotlight(section) ? spotlights[section].settings : undefined,
		}));
		return {key, preview: spotlightPreview, row, column: position.column};
	}

	function configureSpotlight(key, temporary = false) {
		const model = spotlights[key];
		const position = spotlightPosition(key);
		const restoreFocus = () => {
			if (!position) return;
			const configure = canvas.querySelector(`[data-row="${position.row}"][data-column="${position.column}"] [data-home-action="configure-spotlight"]`);
			if (configure) configure.focus();
			else focusSlot(position);
		};
		const cancel = () => {
			if (temporary) {
				if (position && valueAt(position) === key) rows[position.row][position.column] = '';
				delete spotlights[key];
				delete labels[key];
				render();
			}
			restoreFocus();
		};
		if (!model || !window.mscSpotlightEditor) {
			cancel();
			status.textContent = 'The spotlight editor could not open.';
			return;
		}
		window.mscSpotlightEditor.open(model, spotlightContext(key, position), updated => {
			spotlights[key] = updated;
			labels[key] = spotlightLabel(updated);
			render();
			restoreFocus();
			status.textContent = 'Spotlight settings applied. Save the homepage layout to publish your changes.';
		}, cancel);
	}

	function newSpotlightKey() {
		if (typeof crypto.randomUUID === 'function') return `topic-spotlight:${crypto.randomUUID()}`;
		const bytes = crypto.getRandomValues(new Uint8Array(16));
		bytes[6] = (bytes[6] & 15) | 64;
		bytes[8] = (bytes[8] & 63) | 128;
		const hex = Array.from(bytes, value => value.toString(16).padStart(2, '0')).join('');
		return `topic-spotlight:${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
	}

	function addSpotlight() {
		if (!destination || !spotlightDefaults) return;
		const key = newSpotlightKey();
		spotlights[key] = {...spotlightDefaults, settings: {...spotlightDefaults.settings}};
		if (placeSection(key, 'Topic Spotlight')) configureSpotlight(key, true);
		else delete spotlights[key];
	}

	function openLibrary(position) {
		destination = position;
		dialog.querySelector('h2').textContent = `Add section to ${location(position)}`;
		library.replaceChildren();
		const placed = new Set(rows.flat());
		const general = Object.keys(optional).filter(key => key !== 'topic-spotlight' && !hasSpotlight(key));
		for (const [heading, keys] of [['Standard sections', sections], ['Optional sections', general]]) {
			const choices = keys.filter(key => !placed.has(key));
			if (!choices.length) continue;
			const grid = element('div', 'msc-home-library');
			for (const key of choices) {
				const pick = button(labels[key], 'library');
				pick.dataset.section = key;
				if (optional[key]) {
					const description = element('span', 'msc-home-library-description', optional[key]);
					description.id = `msc-home-description-${key}`;
					pick.setAttribute('aria-describedby', description.id);
					pick.append(description);
				}
				grid.append(pick);
			}
			library.append(element('h3', 'msc-home-library-heading', heading), grid);
		}
		if (spotlightDefaults) {
			const grid = element('div', 'msc-home-library');
			grid.append(button('New Topic Spotlight', 'new-spotlight'));
			Object.keys(spotlights).filter(key => !placed.has(key)).forEach(key => {
				const pick = button(labels[key], 'library');
				pick.dataset.section = key;
				grid.append(pick);
			});
			library.append(element('h3', 'msc-home-library-heading', 'Topic Spotlights'), grid);
		}
		if (!library.childElementCount) library.append(element('p', 'description', 'All available sections are on the board.'));
		dialog.showModal();
	}

	dialog.addEventListener('close', () => {
		const search = dialog.querySelector('input[type="search"]');
		if (search) {
			search.value = '';
			search.dispatchEvent(new Event('input'));
		}
		if (destination) focusSlot(destination);
		destination = null;
	});
	// The shared picker normally adds an item to a list. The board places it into the active column instead.
	dialog.addEventListener('msc:editorial-pick', event => {
		event.preventDefault();
		const {value, title} = event.detail;
		if (!placeSection(value, title)) {
			dialog.querySelector('[data-msc-search-status]').textContent = rows.flat().includes(value)
				? 'That timeline is already on the board.' : 'Remove a timeline before adding another.';
		}
	});

	canvas.addEventListener('change', event => {
		const picker = event.target.closest('[data-home-widths]');
		if (!picker) return;
		const row = Number(picker.closest('[data-home-row]').dataset.homeRow);
		const columns = rows[row];
		if (picker.value === 'custom') {
			customRows.add(columns);
			widths[row] ??= equalWidths(columns.length);
		} else {
			customRows.delete(columns);
			widths[row] = widthPresets[columns.length].find(preset => formatPreset(preset) === picker.value)?.slice() || null;
		}
		render();
		canvas.querySelector(picker.value === 'custom'
			? `[data-home-row="${row}"] [data-home-width="0"]`
			: `#msc-home-widths-${row}`).focus();
	});
	canvas.addEventListener('input', event => {
		const input = event.target.closest('[data-home-width]');
		if (!input) return;
		const row = Number(input.closest('[data-home-row]').dataset.homeRow);
		widths[row][Number(input.dataset.homeWidth)] = input.valueAsNumber;
		syncWidths();
	});
	board.addEventListener('click', event => {
		const control = event.target.closest('[data-home-action], [data-home-add-row], [data-home-close]');
		if (!control) return;
		if (control === addRow) {
			moving = null;
			rows.push(['']);
			widths.push(null);
			render();
			focusSlot({row: rows.length - 1, column: 0});
			return;
		}
		if (control.hasAttribute('data-home-close')) { dialog.close(); return; }
		const action = control.dataset.homeAction;
		if (action === 'new-spotlight') { addSpotlight(); return; }
		if (action === 'library') {
			const key = control.dataset.section;
			placeSection(key, labels[key]);
			return;
		}
		if (action === 'cancel-move') {
			const source = moving;
			moving = null;
			render();
			focusSlot(source);
			status.textContent = 'Move canceled.';
			return;
		}

		const row = Number(control.closest('[data-home-row]').dataset.homeRow);
		const slot = control.closest('[data-column]');
		if (slot) {
			const position = slotAt(slot);
			if (action === 'choose') { openLibrary(position); return; }
			if (action === 'configure-spotlight') { configureSpotlight(valueAt(position)); return; }
			if (action === 'move') {
				moving = position;
				render();
				canvas.querySelector('[data-home-action="place"][aria-label^="Cancel"]').focus();
				status.textContent = `Choose a destination for ${labels[valueAt(position)]}.`;
				return;
			}
			if (action === 'place' && moving && !sameSlot(moving, position)) { exchange(moving, position); return; }
			if (action === 'remove') {
				status.textContent = `${labels[valueAt(position)]} removed.`;
				rows[row][position.column] = '';
			}
			moving = null;
			render();
			focusSlot(position);
			return;
		}

		moving = null;
		if (action === 'columns') {
			const count = Number(control.dataset.columns);
			if (count !== rows[row].length) {
				rows[row] = Array.from({length: count}, (_, index) => rows[row][index] || '');
				// The old percentages describe a different set of slots. Begin the new layout with equal widths.
				widths[row] = null;
			}
			render();
			canvas.querySelector(`[data-home-row="${row}"] [data-columns="${count}"]`).focus();
		} else if (action === 'remove-row') {
			rows.splice(row, 1);
			widths.splice(row, 1);
			render();
			focusSlot({row: Math.min(row, rows.length - 1), column: 0});
		} else {
			const target = row + (action === 'row-up' ? -1 : 1);
			[rows[row], rows[target]] = [rows[target], rows[row]];
			[widths[row], widths[target]] = [widths[target], widths[row]];
			render();
			canvas.querySelector(`[data-home-row="${target}"] .msc-home-row-bar button:not(:disabled)`).focus();
			status.textContent = `Row ${row + 1} moved to position ${target + 1}.`;
		}
	});
	board.addEventListener('keydown', event => {
		if (event.key === 'Escape' && moving) {
			moveNotice.querySelector('button').click();
		}
	});
	const clearDrop = () => canvas.querySelector('.is-drop-target')?.classList.remove('is-drop-target');
	canvas.addEventListener('dragstart', event => {
		const grip = event.target.closest('[data-home-grip]');
		if (!grip) return;
		dragging = slotAt(grip.closest('[data-column]'));
		event.dataTransfer.effectAllowed = 'move';
		event.dataTransfer.setData('text/plain', labels[valueAt(dragging)]);
	});
	canvas.addEventListener('dragover', event => {
		const slot = event.target.closest('[data-column]');
		clearDrop();
		if (!dragging || !slot || sameSlot(dragging, slotAt(slot))) return;
		event.preventDefault();
		event.dataTransfer.dropEffect = 'move';
		slot.classList.add('is-drop-target');
	});
	canvas.addEventListener('drop', event => {
		const slot = event.target.closest('[data-column]');
		if (!dragging || !slot) return;
		event.preventDefault();
		const source = dragging;
		dragging = null;
		clearDrop();
		if (!sameSlot(source, slotAt(slot))) exchange(source, slotAt(slot));
	});
	canvas.addEventListener('dragend', () => {
		dragging = null;
		clearDrop();
	});

	render();
	board.hidden = false;
	const url = new URL(window.location.href);
	const edit = url.searchParams.get('edit_spotlight');
	if (hasSpotlight(edit)) {
		url.searchParams.delete('edit_spotlight');
		window.history.replaceState(window.history.state, '', url);
		requestAnimationFrame(() => configureSpotlight(edit));
	}
});
