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

    selectPartner(window.location.hash.startsWith('#evolve-partner-')
        ? window.location.hash.slice('#evolve-partner-'.length) : active.value);
})();
