document.querySelectorAll('[data-coverage-rail]').forEach(rail => {
	const controls = rail.closest('.msc-coverage').querySelector('[data-coverage-controls]');
	if (!controls) return;

	const previous = controls.querySelector('[data-coverage-step="-1"]');
	const next = controls.querySelector('[data-coverage-step="1"]');
	const direction = getComputedStyle(rail).direction === 'rtl' ? -1 : 1;

	const update = () => {
		const distance = rail.scrollWidth - rail.clientWidth;
		const position = rail.scrollLeft * direction;
		controls.hidden = distance <= 1;
		previous.setAttribute('aria-disabled', String(position <= 1));
		next.setAttribute('aria-disabled', String(position >= distance - 1));
		if (controls.hidden) rail.removeAttribute('tabindex');
		else rail.tabIndex = 0;
	};

	controls.addEventListener('click', event => {
		const button = event.target.closest('[data-coverage-step]');
		if (!button || button.getAttribute('aria-disabled') === 'true') return;
		const step = rail.firstElementChild.getBoundingClientRect().width;
		rail.scrollBy({left: step * direction * Number(button.dataset.coverageStep)});
	});
	rail.addEventListener('scroll', update, {passive: true});
	new ResizeObserver(update).observe(rail);
	update();
});
