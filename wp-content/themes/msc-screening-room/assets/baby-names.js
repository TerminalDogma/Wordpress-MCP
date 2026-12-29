// The link also works as ordinary pagination without JavaScript.
(() => {
    const more = document.querySelector('.bn-more-lists');
    const lists = document.querySelector('.bn-citations');
    if (!more || !lists) return;
    more.addEventListener('click', async event => {
        if (event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        if (more.hasAttribute('aria-busy')) return;
        more.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(more.href);
            if (!response.ok || response.redirected) throw new Error('Unavailable list page');
            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            const items = doc.querySelectorAll('.bn-citations > article');
            const next = doc.querySelector('.bn-more-lists');
            if (!items.length || next?.href === more.href) throw new Error('Invalid list page');
            lists.append(...items);
            if (document.activeElement === more) items[0].querySelector('h3 a').focus();
            if (next) more.href = next.href;
            else more.remove();
        } catch {
            window.location.assign(more.href);
        } finally {
            more.removeAttribute('aria-busy');
        }
    });
})();

(() => {
    const panel = document.querySelector('.bn-saved');
    if (!panel) return;
    const key = 'msc-names:' + new URL(panel.dataset.directory).pathname;
    const extra = panel.querySelector('input[type=text]');
    const list = panel.querySelector('ul');
    const count = panel.querySelector('summary span');
    let favorites = new Map();

    const share = panel.querySelector('.bn-share');
    const copy = share.querySelector('.bn-copy');
    const send = share.querySelector('.bn-send');
    const shared = document.querySelector('.bn-shared');
    const shareUrls = new WeakMap();
    const matchShare = shared?.querySelector('.bn-share-matches');
    const validSlug = /^[a-z0-9_%~-]{1,200}$/i;
    let request;
    let snapshotCards = [];

    function updateShare(container, links) {
        const slugs = Array.from(links, link => new URL(link).pathname.split('/').filter(Boolean).pop());
        const url = slugs.length ? panel.dataset.directory + '#names=' + slugs.join(',') : '';
        container.hidden = !url;
        if (shareUrls.get(container) === url) return;
        shareUrls.set(container, url);
        container.querySelector('span').textContent = '';
        container.querySelector('label').hidden = true;
        container.querySelector('input').value = '';
    }

    async function shareList(container, button, native) {
        const url = shareUrls.get(container);
        if (!url) return;
        if (native) {
            try {
                await navigator.share({url});
                return;
            } catch (error) {
                if (error.name === 'AbortError' || url !== shareUrls.get(container)) return;
            }
        } else {
            try {
                await navigator.clipboard.writeText(url);
                if (url === shareUrls.get(container)) container.querySelector('span').textContent = button.dataset.copied;
                return;
            } catch {
                if (url !== shareUrls.get(container)) return;
            }
        }
        container.querySelector('label').hidden = false;
        const input = container.querySelector('input');
        input.value = url;
        input.select();
    }

    copy.addEventListener('click', () => shareList(share, copy, false));
    send.hidden = !navigator.share;
    send.addEventListener('click', () => shareList(share, copy, true));
    if (matchShare) {
        const button = matchShare.querySelector('button');
        if (navigator.share) button.textContent = button.dataset.send;
        button.addEventListener('click', () => shareList(matchShare, button, !!navigator.share));
    }

    // The fragment holds only profile slugs. Resolve titles and links on this site.
    async function openSharedList() {
        request?.abort();
        shared.hidden = true;
        if (!location.hash.startsWith('#names=')) return;
        const slugs = [...new Set(location.hash.slice(7).split(','))];
        const grid = shared.querySelector('.bn-grid');
        const message = shared.querySelector('[role=status]');
        snapshotCards = [];
        grid.replaceChildren();
        message.textContent = '';
        const controller = new AbortController();
        request = controller;
        try {
            if (!slugs.every(slug => validSlug.test(slug))) throw new Error('Invalid list');
            const rows = document.createDocumentFragment();
            for (let i = 0; i < slugs.length; i += 100) {
                const response = await fetch(shared.dataset.resolve, {
                    method: 'POST', credentials: 'omit', signal: controller.signal,
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({slugs: slugs.slice(i, i + 100)})
                });
                if (!response.ok) throw new Error('Lookup failed');
                for (const {name, link} of await response.json()) {
                    const row = shared.querySelector('template').content.cloneNode(true);
                    const anchor = row.querySelector('a');
                    anchor.href = link;
                    anchor.textContent = name;
                    const heart = row.querySelector('button');
                    heart.dataset.name = name;
                    heart.dataset.link = link;
                    heart.setAttribute('aria-label', heart.getAttribute('aria-label') + name);
                    rows.append(row);
                }
            }
            if (!rows.childElementCount) throw new Error('Empty list');
            if (rows.childElementCount < slugs.length) message.textContent = shared.dataset.missing;
            // A static NodeList keeps the original order even after the cards move.
            snapshotCards = rows.querySelectorAll('.bn-result');
            grid.append(rows);
        } catch {
            if (controller.signal.aborted) return;
            message.textContent = shared.dataset.error;
        }
        shared.hidden = false;
        render();
        shared.querySelector('h2').focus();
    }

    function load() {
        try {
            const entries = JSON.parse(localStorage.getItem(key) || '[]');
            favorites = new Map(entries.filter(([link, name]) =>
                typeof name === 'string' && typeof link === 'string' &&
                link.startsWith(panel.dataset.directory.replace(/\/$/, '') + '/')
            ));
        } catch { /* Keep the list usable in memory when storage is blocked. */ }
    }

    // Compare exact profile links locally, preserving the spelling and order in the snapshot.
    function compareFavorites() {
        const summary = shared.querySelector('.bn-comparison');
        const grid = shared.querySelector('.bn-grid');
        const mutual = [];
        const remaining = [];
        for (const card of snapshotCards) {
            const match = favorites.has(card.querySelector('.bn-heart').dataset.link);
            card.classList.toggle('bn-match', match);
            card.querySelector('.bn-match-label').hidden = !match;
            (match ? mutual : remaining).push(card);
        }

        // Keep keyboard and screen reader order consistent with the visible grid.
        const ordered = mutual.concat(remaining);
        if (ordered.some((card, index) => card !== grid.children[index])) {
            const active = document.activeElement;
            const restoreFocus = grid.contains(active);
            const keyboard = active.matches(':focus-visible');
            grid.replaceChildren(...ordered);
            if (restoreFocus) active.focus({preventScroll: !keyboard});
        }
        updateShare(matchShare, mutual.map(card => card.querySelector('.bn-heart').dataset.link));
        const matches = mutual.length;
        const labels = summary.dataset;
        let text = '';
        if (ordered.length) {
            if (!favorites.size) text = labels.empty;
            else if (!matches) text = labels.none;
            else text = matches === 1 ? labels.one : labels.many.replace('%d', matches);
        }
        if (summary.textContent !== text) summary.textContent = text;
    }

    function render() {
        count.textContent = favorites.size;
        updateShare(share, favorites.keys());
        for (const button of document.querySelectorAll('.bn-heart')) {
            button.hidden = false;
            button.setAttribute('aria-pressed', favorites.has(button.dataset.link));
        }
        if (shared && !shared.hidden) compareFavorites();
        list.replaceChildren();
        for (const [link, name] of favorites) {
            const row = document.createElement('li');
            const full = (name + ' ' + extra.value).trim();
            const initials = document.createElement('b');
            initials.textContent = full.split(/\s+/).map(word => Array.from(word)[0]).join('').toLocaleUpperCase();
            const profile = document.createElement('a');
            profile.href = link;
            profile.textContent = full;
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.textContent = '×';
            remove.setAttribute('aria-label', panel.dataset.remove + ' ' + name);
            remove.addEventListener('click', () => {
                favorites.delete(link);
                save();
                (list.querySelector('button') || panel.querySelector('summary')).focus();
            });
            row.append(initials, profile, remove);
            list.append(row);
        }
    }

    function save() {
        try { localStorage.setItem(key, JSON.stringify([...favorites])); } catch { /* Private browsing. */ }
        render();
    }

    panel.closest('.bn').addEventListener('click', event => {
        const button = event.target.closest('.bn-heart');
        if (!button) return;
        const {link, name} = button.dataset;
        if (favorites.has(link)) favorites.delete(link);
        else favorites.set(link, name);
        save();
    });
    if (shared) {
        window.addEventListener('hashchange', openSharedList);
        openSharedList();
    }
    extra.addEventListener('input', render);
    window.addEventListener('pageshow', () => { load(); render(); });
    window.addEventListener('storage', event => {
        if (event.key === key) { load(); render(); }
    });
    panel.hidden = false;
    load();
    render();
})();
