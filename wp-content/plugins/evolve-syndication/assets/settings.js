(() => {
    const screen = document.querySelector('[data-es-settings]');
    if (!screen) return;

    const form = screen.querySelector('form');
    const active = form.elements.syndication_partner;
    const panels = Array.from(form.querySelectorAll('[data-es-partner]'));
    const tabs = Array.from(screen.querySelectorAll('[data-es-tab]'));

    function selectPartner(key) {
        if (!panels.some(panel => panel.dataset.esPartner === key)) return;
        active.value = key;
        panels.forEach(panel => { panel.hidden = panel.dataset.esPartner !== key; });
        tabs.forEach(tab => {
            if (tab.dataset.esTab === key) tab.setAttribute('aria-current', 'location');
            else tab.removeAttribute('aria-current');
        });
    }

    tabs.forEach(tab => tab.addEventListener('click', event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        selectPartner(tab.dataset.esTab);
        const url = new URL(window.location.href);
        url.searchParams.set('partner', active.value);
        url.hash = '';
        window.history.replaceState(window.history.state, '', url);
    }));

    // Reveal the field's section if HTML validation prevents saving.
    let revealingInvalidField = false;
    form.addEventListener('invalid', event => {
        if (revealingInvalidField) return;
        const panel = event.target.closest('[data-es-partner]');
        if (!panel) return;
        revealingInvalidField = true;
        window.setTimeout(() => { revealingInvalidField = false; });
        selectPartner(panel.dataset.esPartner);
        const section = event.target.closest('details');
        if (section) section.open = true;
    }, true);

    panels.forEach(panel => {
        const key = panel.dataset.esPartner;
        const link = panel.querySelector('.es-feed-url input');
        const copy = panel.querySelector('[data-es-copy]');
        const copyStatus = panel.querySelector('.es-copy-status');
        const auth = panel.querySelector('#' + key + '-auth_mode');
        const format = panel.querySelector('#' + key + '-format');

        function syncFields() {
            panel.querySelector('#' + key + '-basic_user').closest('tr').hidden = auth.value !== 'basic';
            panel.querySelector('#' + key + '-header_name').closest('tr').hidden = auth.value !== 'header';
            panel.querySelector('#' + key + '-secret').closest('tr').hidden = auth.value === 'public';
            const jsonDates = panel.querySelector('#' + key + '-json_date_format');
            if (format && jsonDates) jsonDates.closest('tr').hidden = format.value !== 'json';
        }

        auth.addEventListener('change', syncFields);
        if (format) format.addEventListener('change', syncFields);
        syncFields();

        copy.hidden = false;
        copy.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(link.value);
                copyStatus.textContent = 'Feed URL copied.';
            } catch {
                link.focus();
                link.select();
                copyStatus.textContent = 'Feed URL selected. Copy it from the field.';
            }
        });
    });

    screen.querySelectorAll('[data-es-taxonomy]').forEach(picker => {
        const input = picker.querySelector('input[type="search"]');
        const value = picker.querySelector('input[type="hidden"]');
        const selected = picker.querySelector('.es-term-selected');
        const matches = picker.querySelector('.es-term-matches');
        const status = picker.querySelector('[role="status"]');
        const ids = new Set(value.value.split(',').filter(Boolean));
        let pending;
        let searchVersion = 0;

        function syncSelection() {
            value.value = Array.from(ids).join(',');
            selected.hidden = !selected.children.length;
        }

        function addRemoveButton(term) {
            const label = term.querySelector('span').textContent;
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'es-term-remove';
            remove.textContent = '×';
            remove.setAttribute('aria-label', 'Remove ' + label);
            remove.addEventListener('click', () => {
                ids.delete(term.dataset.esTerm);
                term.remove();
                syncSelection();
                input.focus();
                search();
            });
            term.append(remove);
        }

        function selectTerm(id, label) {
            ids.add(id);
            const term = document.createElement('li');
            term.dataset.esTerm = id;
            const name = document.createElement('span');
            name.textContent = label;
            term.append(name);
            addRemoveButton(term);
            selected.append(term);
            syncSelection();
            input.value = '';
            input.focus();
            search();
        }

        function search() {
            window.clearTimeout(pending);
            const version = ++searchVersion;
            const query = input.value.trim();
            matches.replaceChildren();
            status.textContent = '';
            if (query.length < 2) return;

            pending = window.setTimeout(async () => {
                const params = new URLSearchParams({ taxonomy: picker.dataset.esTaxonomy, q: query });
                try {
                    const terms = await window.wp.apiFetch({ path: '/evolve-syndication/v1/terms?' + params });
                    if (version !== searchVersion) return;
                    const available = terms.filter(term => !ids.has(String(term.id)));
                    status.textContent = available.length
                        ? (available.length === 1 ? '1 match' : available.length + ' matches')
                        : 'No additional matches.';
                    available.forEach(term => {
                        const row = document.createElement('li');
                        const button = document.createElement('button');
                        button.type = 'button';
                        button.className = 'button';
                        button.textContent = term.label;
                        button.addEventListener('click', () => selectTerm(String(term.id), term.label));
                        row.append(button);
                        matches.append(row);
                    });
                } catch {
                    if (version === searchVersion) status.textContent = 'Search unavailable. Try again.';
                }
            }, 250);
        }

        for (const term of selected.children) addRemoveButton(term);
        syncSelection();
        input.disabled = false;
        input.addEventListener('input', search);
        input.addEventListener('keydown', event => {
            if (event.key === 'Enter') event.preventDefault();
        });
    });

    selectPartner(window.location.hash.startsWith('#evolve-partner-')
        ? window.location.hash.slice('#evolve-partner-'.length) : active.value);
})();
