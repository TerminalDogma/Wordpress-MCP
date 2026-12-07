document.addEventListener('DOMContentLoaded', () => {
	'use strict';
	const rows = list => Array.from(list.children).filter(child => child.hasAttribute('data-msc-row'));
	const valueOf = row => row.querySelector('input[type="hidden"]').value;
	const make = (name, text = '') => {
		const node = document.createElement(name);
		node.textContent = text;
		return node;
	};
	const button = (label, attribute, value = '') => {
		const node = make('button', label);
		node.type = 'button';
		node.className = 'button';
		node.setAttribute(attribute, value);
		return node;
	};
	const buildRow = (title, value, name, ordered) => {
		const row = make('li');
		row.className = 'msc-editorial-row';
		row.setAttribute('data-msc-row', '');
		if (ordered) {
			const grip = make('span');
			grip.className = 'dashicons dashicons-menu msc-editorial-drag';
			grip.draggable = true;
			grip.setAttribute('aria-hidden', 'true');
			grip.setAttribute('data-msc-drag', '');
			row.append(grip);
		}
		const input = make('input');
		input.type = 'hidden';
		input.name = name;
		input.value = value;
		const nameLabel = make('span', title);
		nameLabel.className = 'msc-editorial-row-title';
		nameLabel.setAttribute('data-msc-row-title', '');
		row.append(input, nameLabel);
		if (ordered) {
			row.append(button('Move up', 'data-msc-move', '-1'), button('Move down', 'data-msc-move', '1'));
		}
		row.append(button('Remove', 'data-msc-remove'));
		return row;
	};

	const board = document.querySelector('[data-msc-max-columns]');
	if (board) {
		const picker = document.getElementById('msc-home-add-section');
		const add = document.querySelector('[data-msc-add-section]');
		const maxColumns = Number(board.dataset.mscMaxColumns);
		const updateBoard = () => {
			const groups = [];
			const sections = rows(board);
			sections.forEach((row, index) => {
				let join = row.querySelector('.msc-home-join input');
				if (!join) {
					const label = make('label', ' Beside previous section');
					label.className = 'msc-home-join';
					join = make('input');
					join.type = 'checkbox';
					join.name = 'msc_home_join[]';
					join.value = valueOf(row);
					label.prepend(join);
					row.append(label);
				}
				let group = groups.at(-1);
				join.disabled = index === 0;
				if (!group || group.length >= maxColumns) join.checked = false;
				if (!join.checked) {
					group = [];
					groups.push(group);
				}
				group.push(row);
			});
			groups.forEach(group => group.forEach((row, index) => {
				const span = 12 / group.length;
				row.style.gridColumn = `${index * span + 1} / span ${span}`;
			}));
			const selected = new Set(sections.map(valueOf));
			Array.from(picker.options).forEach(option => { option.disabled = selected.has(option.value); });
			if (picker.selectedOptions[0]?.disabled) picker.value = '';
			add.disabled = !picker.value;
		};
		picker.addEventListener('change', updateBoard);
		board.addEventListener('change', updateBoard);
		add.addEventListener('click', () => {
			const option = picker.selectedOptions[0];
			if (!option?.value || option.disabled) return;
			board.append(buildRow(option.textContent, option.value, 'msc_home_order[]', true));
			updateBoard();
			picker.focus();
		});
		new MutationObserver(updateBoard).observe(board, {childList: true});
		updateBoard();
	}

	document.querySelectorAll('[data-msc-ordered]').forEach(list => {
		let dragged;
		const notice = make('p');
		notice.className = 'screen-reader-text';
		notice.setAttribute('role', 'status');
		list.after(notice);
		const announceMove = row => {
			notice.textContent = row.querySelector('[data-msc-row-title]').textContent + ' moved to position ' + (rows(list).indexOf(row) + 1) + '.';
		};
		list.addEventListener('click', event => {
			const control = event.target.closest('button');
			const row = control?.closest('[data-msc-row]');
			if (!row) return;
			if (control.hasAttribute('data-msc-remove')) {
				const focusTarget = (row.nextElementSibling || row.previousElementSibling)?.querySelector('button') ||
					document.getElementById('search-' + list.id);
				notice.textContent = row.querySelector('[data-msc-row-title]').textContent + ' removed.';
				row.remove();
				focusTarget?.focus();
			} else if (control.hasAttribute('data-msc-move')) {
				const up = control.dataset.mscMove === '-1';
				const target = up ? row.previousElementSibling : row.nextElementSibling;
				if (!target) return;
				if (up) target.before(row);
				else target.after(row);
				control.focus();
				announceMove(row);
			}
		});
		list.addEventListener('dragstart', event => {
			if (!event.target.closest('[data-msc-drag]')) return;
			dragged = event.target.closest('[data-msc-row]');
			event.dataTransfer.effectAllowed = 'move';
			event.dataTransfer.setData('text/plain', 'Reorder item');
			dragged.classList.add('is-dragging');
		});
		list.addEventListener('dragover', event => {
			if (dragged && event.target.closest('[data-msc-row]')) event.preventDefault();
		});
		list.addEventListener('drop', event => {
			const target = event.target.closest('[data-msc-row]');
			if (!dragged || !target || dragged === target) return;
			event.preventDefault();
			const rect = target.getBoundingClientRect();
			if (event.clientY < rect.top + rect.height / 2) target.before(dragged);
			else target.after(dragged);
			announceMove(dragged);
		});
		list.addEventListener('dragend', () => {
			dragged?.classList.remove('is-dragging');
			dragged = null;
		});
	});

	document.querySelectorAll('[data-msc-picker]').forEach(picker => {
		const input = picker.querySelector('input[type="search"]');
		const results = picker.querySelector('[data-msc-results]');
		const status = picker.querySelector('[data-msc-search-status]');
		const list = document.getElementById(picker.dataset.target);
		const limit = Number(picker.dataset.limit);
		const prefix = picker.dataset.prefix || '';
		const picked = () => rows(list).filter(row => valueOf(row).startsWith(prefix));
		let timeout, active;
		async function search(query) {
			if (active) active.abort();
			const controller = new AbortController();
			active = controller;
			const url = new URL(picker.dataset.endpoint);
			url.search = new URLSearchParams({
				action: 'msc_editorial_lookup',
				_ajax_nonce: picker.dataset.nonce,
				mode: picker.dataset.mode,
				q: query
			});
			status.textContent = 'Searching…';
			try {
				const response = await fetch(url, {credentials: 'same-origin', signal: controller.signal});
				const result = await response.json();
				if (!response.ok || !result.success) throw new Error('Search failed');
				if (active !== controller) return;
				results.replaceChildren();
				result.data.forEach(item => {
					const choice = make('li');
					const pick = button(item.title, 'data-msc-pick');
					pick.addEventListener('click', () => {
						const value = prefix + item.id;
						const existing = picked();
						if (existing.some(row => valueOf(row) === value)) {
							status.textContent = item.title + ' is already selected.';
							return;
						}
						if (limit !== 1 && existing.length >= limit) {
							status.textContent = 'Remove an item before adding another.';
							return;
						}
						if (limit === 1) existing.forEach(row => row.remove());
						const title = prefix ? 'Coverage: ' + item.title : item.title;
						list.append(buildRow(title, value, picker.dataset.name, limit !== 1));
						input.value = '';
						results.replaceChildren();
						status.textContent = item.title + ' added.';
						input.focus();
					});
					choice.append(pick);
					results.append(choice);
				});
				status.textContent = result.data.length ? result.data.length + ' results.' : 'No matching published items.';
			} catch (error) {
				if (error.name !== 'AbortError' && active === controller) status.textContent = 'Search failed. Please try again.';
			}
		}
		input.addEventListener('input', () => {
			clearTimeout(timeout);
			active?.abort();
			results.replaceChildren();
			const query = input.value.trim();
			if (query.length < 2) {
				status.textContent = query ? 'Enter at least two characters.' : '';
				return;
			}
			timeout = setTimeout(() => search(query), 240);
		});
		input.addEventListener('keydown', event => {
			if (event.key === 'Enter') {
				event.preventDefault();
				results.querySelector('button')?.focus();
			}
		});
	});
});
