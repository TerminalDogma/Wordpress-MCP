(() => {
    const panel = document.querySelector('[data-crosspost-id]');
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

    panel.addEventListener('change', update);
    send.addEventListener('click', async () => {
        const id = Number(panel.dataset.crosspostId);
        const editor = panel.dataset.blockEditor === '1' ? window.wp.data.select('core/editor') : null;
        if (editor?.isEditedPostDirty() || editor?.isSavingPost()) {
            status.textContent = 'Save the source post before sending drafts.';
            return;
        }
        const sites = boxes.filter(box => box.checked).map(box => Number(box.value));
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
})();
