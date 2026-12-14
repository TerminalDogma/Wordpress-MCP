(() => {
    function setup(panel, editor = null) {
        if (!panel) return;
        const marked = panel.querySelector('[name="evolve_crossposts_marked"]');
        const boxes = [...panel.querySelectorAll('[name="evolve_crossposts_sites[]"]')];
        const send = panel.querySelector('[data-crosspost-send]');
        const status = panel.querySelector('[data-crosspost-status]');
        let sending = false;

        function update() {
            boxes.forEach(box => { box.disabled = !marked.checked || sending; });
            send.disabled = sending || !marked.checked || !boxes.some(box => box.checked);
        }

        function report(row) {
            const result = panel.querySelector('[data-crosspost-site="' + row.site + '"] [data-crosspost-result]');
            if (!result) return;
            if (row.error) {
                result.textContent = row.error;
                return;
            }
            const label = (row.existing ? 'Existing crosspost' : 'Draft created') + ' · ' + row.status;
            const link = document.createElement(row.url ? 'a' : 'span');
            link.textContent = label;
            if (row.url) link.href = row.url;
            result.replaceChildren(link);
        }

        const selection = () => boxes.filter(box => box.checked).map(box => Number(box.value));

        panel.addEventListener('change', () => {
            update();
            if (editor) {
                window.wp.data.dispatch('core/editor').editPost({
                    [panel.dataset.crosspostField]: { marked: marked.checked, sites: selection() },
                });
            }
        });
        send.addEventListener('click', async () => {
            const id = Number(panel.dataset.crosspostId);
            const edits = editor?.getPostEdits?.() || {};
            const changed = ['title', 'content', 'excerpt', 'featured_media'].some(field => Object.hasOwn(edits, field));
            if (changed || editor?.isSavingPost()) {
                status.textContent = 'Save the source post before sending drafts.';
                return;
            }
            const sites = selection();
            sending = true;
            update();
            status.textContent = 'Sending drafts…';
            try {
                const results = await window.wp.apiFetch({
                    path: '/evolve-crossposts/v1/posts/' + id + '/send',
                    method: 'POST',
                    data: { sites },
                });
                results.forEach(report);
                status.textContent = results.some(row => row.error) ? 'Check the result for each selected site.' : 'Crosspost drafts are ready to review.';
            } catch (error) {
                status.textContent = error.message || 'WordPress could not send the drafts.';
            } finally {
                sending = false;
                update();
            }
        });
        update();
    }

    const template = document.getElementById('evolve-crossposts-template');
    if (!template) {
        setup(document.querySelector('[data-crosspost-id]'));
        return;
    }

    const { createElement: el, useEffect, useRef } = window.wp.element;
    const { PluginDocumentSettingPanel } = window.wp.editor;

    function Fields() {
        const root = useRef(null);
        useEffect(() => {
            root.current.replaceChildren(template.content.cloneNode(true));
            setup(root.current.querySelector('[data-crosspost-id]'), window.wp.data.select('core/editor'));
        }, []);
        return el('div', { ref: root });
    }

    window.wp.plugins.registerPlugin('evolve-crossposts', {
        render: () => el(PluginDocumentSettingPanel, { name: 'destinations', title: 'Crossposts' }, el(Fields)),
    });
})();
