document.addEventListener('DOMContentLoaded', () => {
    const guide = document.querySelector('#episodes[data-show-uuid]');
    if (!guide) return;
    const content = guide.querySelector('.episode-guide-content');
    const status = guide.querySelector('.episode-load-status');
    if (!content || !status) return;
    let request;

    async function loadSeason(url, pushHistory, keyboardLink) {
        if (request) request.abort();
        const controller = new AbortController(); request = controller;
        guide.dataset.loading = 'true';
        content.setAttribute('aria-busy', 'true');
        status.textContent = 'Loading episodes…';
        try {
            const fragment = new URL(url);
            fragment.searchParams.set('msc_fragment', 'episodes');
            const response = await fetch(fragment.href, {
                signal: controller.signal, credentials: 'same-origin',
                headers: {'Accept': 'text/html'}
            });
            if (!response.ok) throw new Error('Episodes could not be loaded. Please try the season link again.');
            const nextDocument = new DOMParser().parseFromString(await response.text(), 'text/html');
            const nextGuide = nextDocument.querySelector('#episodes[data-show-uuid]');
            const nextContent = nextGuide?.querySelector('.episode-guide-content');
            if (!nextContent || nextGuide.dataset.showUuid !== guide.dataset.showUuid) {
                throw new Error('Episodes could not be loaded. Please try the season link again.');
            }
            if (request !== controller || controller.signal.aborted) return;
            const restoreFocus = keyboardLink && document.activeElement === keyboardLink;
            content.replaceChildren(...nextContent.childNodes);
            if (restoreFocus) {
                const replacement = Array.from(content.querySelectorAll('.season-pagination a,.episode-pagination a')).find(link => link.href === url.href);
                (replacement || content.querySelector('.season-pagination a[aria-current="page"]'))?.focus({preventScroll: true});
            }
            const nextFooter = nextDocument.querySelector('#msc-source-footer');
            const footer = document.querySelector('#msc-source-footer');
            if (footer && nextFooter) {
                const currentList = footer.querySelector('.msc-footer-credits ul');
                const nextList = nextFooter.querySelector('.msc-footer-credits ul');
                if (!currentList && nextList) footer.append(...nextFooter.childNodes);
                if (currentList && nextList) {
                    const credits = new Set([...currentList.children].map(item => item.innerHTML));
                    for (const item of [...nextList.children]) {
                        if (!credits.has(item.innerHTML)) currentList.append(item);
                    }
                }
            }
            if (pushHistory) history.pushState({}, '', url.href);
            status.textContent = '';
        } catch (error) {
            if (error.name !== 'AbortError' && request === controller) {
                status.textContent = 'Episodes could not be loaded. Please try the season link again.';
            }
        } finally {
            if (request === controller) {
                content.setAttribute('aria-busy', 'false');
                delete guide.dataset.loading;
            }
        }
    }

    guide.addEventListener('click', event => {
        const link = event.target.closest('.season-pagination a,.episode-pagination a');
        if (!link || !guide.contains(link) || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || link.target || link.hasAttribute('download')) return;
        const url = new URL(link.href);
        if (url.origin !== location.origin || url.pathname !== location.pathname) return;
        event.preventDefault();
        loadSeason(url, true, event.detail === 0 ? link : null);
    });
    window.addEventListener('popstate', () => loadSeason(new URL(location.href), false));
});
