document.addEventListener('DOMContentLoaded', () => {
    const root = document.querySelector('#msc-bulk-publish');
    if (!root) return;
    let running = false, active = false;
    const start = root.querySelector('[data-bulk-start]');
    const pause = root.querySelector('[data-bulk-pause]');
    const progress = root.querySelector('progress');
    const status = root.querySelector('.msc-bulk-status');
    const results = root.querySelector('.msc-bulk-results');
    const complete = () => progress.value >= progress.max;
    function updateControls() {
        start.disabled = running || active || complete();
        pause.disabled = !running || complete();
    }
    async function step() {
        if (!running || active || complete()) return;
        active = true;
        updateControls();
        try {
            const url = new URL(root.dataset.endpoint, document.baseURI);
            url.searchParams.set('from', results.children.length);
            const response = await fetch(url, {method: 'POST', credentials: 'same-origin', headers: {'X-WP-Nonce': root.dataset.nonce}});
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'Publication could not continue.');
            progress.value = data.index;
            status.textContent = `${data.index} / ${data.total} processed · ${data.published} published · ${data.skipped} skipped`;
            results.append(...data.results.map(result => {
                const li = document.createElement('li');
                li.textContent = `${result.title} — ${result.status}${result.detail ? `. ${result.detail}` : ''}`;
                return li;
            }));
            if (complete()) running = false;
        } catch (error) { running = false; status.textContent = error.message; }
        finally { active = false; updateControls(); if (running) setTimeout(step, 100); }
    }
    start.addEventListener('click', () => { running = true; step(); });
    pause.addEventListener('click', () => { running = false; updateControls(); });
    updateControls();
});
