document.addEventListener('DOMContentLoaded', () => {
	const board = document.querySelector('[data-msc-home-board]');
	if (!board) return;

	const {rows, sections, labels, optional, maxColumns, maxRows} = JSON.parse(board.dataset.mscHomeBoard);
	const canvas = board.querySelector('[data-home-canvas]');
	const addRow = board.querySelector('[data-home-add-row]');
	const status = board.querySelector('[data-home-status]');
	const moveNotice = board.querySelector('[data-home-move-notice]');
	const dialog = board.querySelector('[data-home-dialog]');
	const library = board.querySelector('[data-home-library]');
	const field = board.closest('form').elements.msc_home_rows;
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

	function render() {
		field.value = JSON.stringify(rows);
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
			const rowActions = element('div', 'msc-home-row-actions');
			const up = button('Up', 'row-up', `Move row ${row + 1} up`);
			const down = button('Down', 'row-down', `Move row ${row + 1} down`);
			up.disabled = row === 0;
			down.disabled = row === rows.length - 1;
			rowActions.append(up, down, button('Remove row', 'remove-row', `Remove row ${row + 1}`));
			bar.append(rowActions);
			group.append(bar);

			const slots = element('div', 'msc-home-slots');
			slots.style.setProperty('--columns', columns.length);
			columns.forEach((key, column) => {
				const position = {row, column};
				const slot = element('div', `msc-home-slot${key ? '' : ' is-empty'}`);
				slot.dataset.row = row;
				slot.dataset.column = column;
				const caption = element('div', 'msc-home-slot-caption', `Column ${column + 1}`);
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

	function openLibrary(position) {
		destination = position;
		dialog.querySelector('h2').textContent = `Add section to ${location(position)}`;
		library.replaceChildren();
		const placed = new Set(rows.flat());
		for (const [heading, keys] of [['Standard sections', sections], ['Optional sections', Object.keys(optional)]]) {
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
	dialog.addEventListener('msc:editorial-pick', event => {
		event.preventDefault();
		const {value, title} = event.detail;
		if (!placeSection(value, title)) {
			dialog.querySelector('[data-msc-search-status]').textContent = rows.flat().includes(value)
				? 'That timeline is already on the board.' : 'Remove a timeline before adding another.';
		}
	});

	board.addEventListener('click', event => {
		const control = event.target.closest('[data-home-action], [data-home-add-row], [data-home-close]');
		if (!control) return;
		if (control === addRow) {
			moving = null;
			rows.push(['']);
			render();
			focusSlot({row: rows.length - 1, column: 0});
			return;
		}
		if (control.hasAttribute('data-home-close')) { dialog.close(); return; }
		const action = control.dataset.homeAction;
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
			rows[row] = Array.from({length: count}, (_, index) => rows[row][index] || '');
			render();
			canvas.querySelector(`[data-home-row="${row}"] [data-columns="${count}"]`).focus();
		} else if (action === 'remove-row') {
			rows.splice(row, 1);
			render();
			focusSlot({row: Math.min(row, rows.length - 1), column: 0});
		} else {
			const target = row + (action === 'row-up' ? -1 : 1);
			[rows[row], rows[target]] = [rows[target], rows[row]];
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
	board.closest('form').querySelector('[value="save"]').disabled = false;
});
