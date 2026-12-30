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
    const mode = share.querySelector('.bn-share-mode');
    const combinedOption = mode.querySelector('[value=combined]');
    const alphabet = new Intl.Collator(panel.closest('[lang]').lang);
    let incoming = '';
    let combined = '';
    const shareUrls = new WeakMap();
    const matchShare = shared?.querySelector('.bn-share-matches');
    const validSlug = /^[a-z0-9_%~-]{1,200}$/i;
    let request;
    let snapshotCards = [];

    function profileSlug(link) {
        return new URL(link).pathname.split('/').filter(Boolean).pop();
    }

    function snapshot(type, slugs) {
        return slugs.length ? panel.dataset.directory + '#' + type + '=' + slugs.join(',') : '';
    }

    function updateShare(container, url) {
        if (shareUrls.get(container) === url) return;
        shareUrls.set(container, url);
        container.querySelector('span').textContent = '';
        container.querySelector('.bn-manual-link').hidden = true;
        container.querySelector('input').value = '';
    }

    function updateChoices() {
        // Never fall back to sharing all names if the last match disappears.
        combinedOption.disabled = !combined;
        share.hidden = !favorites.size;
        share.querySelector('.bn-share-help').hidden = !!combined;
        let url = combined;
        if (mode.value === 'alpha') {
            const sorted = [...favorites].sort((a, b) => alphabet.compare(a[1], b[1]));
            url = snapshot('alpha', sorted.map(([link]) => profileSlug(link)));
        } else if (mode.value === 'ranked') {
            url = snapshot('ranked', Array.from(favorites.keys(), profileSlug));
        }
        updateShare(share, url);
        copy.disabled = send.disabled = !url;
        if (matchShare) {
            const preview = matchShare.querySelector('.bn-preview');
            preview.hidden = !combined;
            if (combined) preview.href = combined;
            else preview.removeAttribute('href');
            matchShare.hidden = !combined;
            updateShare(matchShare, combined);
        }
    }
    mode.addEventListener('change', updateChoices);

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
        container.querySelector('.bn-manual-link').hidden = false;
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
        combined = '';
        updateChoices();
        const fragment = /^#(names|ranked|alpha|combined)=(.*)$/.exec(location.hash);
        if (!fragment) return;
        incoming = fragment[1];
        shared.querySelector('h2').textContent = shared.dataset[incoming] || shared.dataset.title;
        const slugs = [...new Set(fragment[2].split(','))];
        const grid = shared.querySelector('.bn-grid');
        const message = shared.querySelector('[role=status]');
        snapshotCards = [];
        grid.replaceChildren();
        message.textContent = '';
        const controller = new AbortController();
        request = controller;
        try {
            if (!slugs.every(slug => validSlug.test(slug))) throw new Error('Invalid list');
            const positions = new Map(slugs.map((slug, i) => [slug, i + 1]));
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
                    const rank = positions.get(profileSlug(link)) ?? rows.childElementCount + 1;
                    row.querySelector('.bn-result').dataset.partnerRank = rank;
                    row.querySelector('.bn-partner').textContent = '#' + rank;
                    row.querySelector('.bn-sender-rank').textContent = '#' + rank;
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
            if (controller.signal.aborted) return;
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
        const ranks = new Map(Array.from(favorites.keys(), (link, i) => [link, i + 1]));
        const alphabetical = incoming === 'alpha';
        const frozen = incoming === 'combined';
        const mutual = [];
        const remaining = [];
        for (const card of snapshotCards) {
            const {link, name} = card.querySelector('.bn-heart').dataset;
            const rank = ranks.get(link);
            const match = frozen || rank !== undefined;
            card.classList.toggle('bn-match', match);
            card.querySelector('.bn-match-label').hidden = !match;
            card.querySelector('.bn-sender-rank').hidden = alphabetical || (match && !frozen);
            card.querySelector('.bn-ranks').hidden = !match || alphabetical || frozen;
            if (frozen) continue;
            if (match) {
                card.querySelector('.bn-yours').textContent = '#' + rank;
                mutual.push({card, link, name, total: rank + Number(card.dataset.partnerRank)});
            } else {
                remaining.push(card);
            }
        }
        // Partners may open each other's lists in either direction. Use a symmetric tie-break.
        mutual.sort((a, b) => a.total - b.total || alphabet.compare(a.name, b.name) || a.link.localeCompare(b.link));
        shared.querySelector('.bn-rank-note').hidden = alphabetical || mutual.length < 2;

        // Keep keyboard and screen reader order consistent with the visible grid.
        const ordered = incoming === 'names' ? mutual.map(item => item.card).concat(remaining) : [...snapshotCards];
        if (ordered.some((card, index) => card !== grid.children[index])) {
            const active = document.activeElement;
            const restoreFocus = grid.contains(active);
            const keyboard = active.matches(':focus-visible');
            grid.replaceChildren(...ordered);
            if (restoreFocus) active.focus({preventScroll: !keyboard});
        }
        // Encode only the resulting order. Neither list's private entries are needed.
        if (!frozen && !alphabetical) {
            combined = snapshot('combined', mutual.map(item => profileSlug(item.link)));
        }
        const matches = mutual.length;
        const labels = summary.dataset;
        let text = '';
        if (!frozen && ordered.length) {
            if (!favorites.size) text = labels.empty;
            else if (!matches) text = labels.none;
            else text = matches === 1 ? labels.one : labels.many.replace('%d', matches);
        }
        if (summary.textContent !== text) summary.textContent = text;
    }

    const rankHelp = panel.querySelector('.bn-rank-help');
    let selected = null;
    let drag = null;
    let ignoreClick = false;

    function moveName(from, to) {
        if (from === to || to < 0 || to >= favorites.size) return;
        const entries = [...favorites];
        const [entry] = entries.splice(from, 1);
        entries.splice(to, 0, entry);
        favorites = new Map(entries);
        save();
        list.children[to].querySelector('.bn-rank').focus();
    }

    function selectRank(handle) {
        selected?.setAttribute('aria-pressed', 'false');
        selected = handle;
        selected?.setAttribute('aria-pressed', 'true');
    }

    function position(handle) {
        return Array.prototype.indexOf.call(list.children, handle.parentElement);
    }

    // Tapping two ranks is an alternative to dragging.
    list.addEventListener('click', event => {
        const handle = event.target.closest('.bn-rank');
        if (!handle || (ignoreClick && event.detail)) return;
        if (selected && selected !== handle) moveName(position(selected), position(handle));
        else selectRank(selected ? null : handle);
    });

    list.addEventListener('keydown', event => {
        const handle = event.target.closest('.bn-rank');
        if (!handle) return;
        const i = position(handle);
        const targets = {ArrowUp: i - 1, ArrowLeft: i - 1, ArrowDown: i + 1, ArrowRight: i + 1,
            Home: 0, End: favorites.size - 1};
        if (Object.hasOwn(targets, event.key)) {
            event.preventDefault();
            moveName(i, targets[event.key]);
        }
    });

    function stopDrag() {
        if (!drag) return;
        cancelAnimationFrame(drag.frame);
        drag.target?.classList.remove('bn-drop');
        drag.row.classList.remove('bn-dragging');
        drag.row.style.removeProperty('transform');
        drag = null;
    }

    function trackDrag() {
        const d = drag;
        const edge = d.y < 48 ? -10 : d.y > innerHeight - 48 ? 10 : 0;
        if (edge) window.scrollBy({top: edge, behavior: 'instant'});
        const dx = d.x - d.startX;
        const dy = d.y - d.startY + window.scrollY - d.scroll;
        d.row.style.transform = 'translate(' + dx + 'px,' + dy + 'px)';
        const hit = document.elementFromPoint(d.x, d.y)?.closest('li');
        d.target?.classList.remove('bn-drop');
        d.target = hit?.parentElement === list ? hit : null;
        d.target?.classList.add('bn-drop');
        if (edge) d.frame = requestAnimationFrame(trackDrag);
    }

    list.addEventListener('pointerdown', event => {
        const handle = event.target.closest('.bn-rank');
        if (!handle || !event.isPrimary || event.button !== 0 || drag) return;
        ignoreClick = false;
        handle.setPointerCapture(event.pointerId);
        drag = {id: event.pointerId, row: handle.parentElement, startX: event.clientX,
            startY: event.clientY, scroll: window.scrollY, from: position(handle)};
    });

    list.addEventListener('pointermove', event => {
        if (drag?.id !== event.pointerId) return;
        drag.x = event.clientX;
        drag.y = event.clientY;
        if (!drag.moving) {
            if (Math.hypot(drag.x - drag.startX, drag.y - drag.startY) < 5) return;
            selectRank(null);
            ignoreClick = true;
            drag.moving = true;
            drag.row.classList.add('bn-dragging');
        }
        cancelAnimationFrame(drag.frame);
        trackDrag();
    });

    list.addEventListener('pointerup', event => {
        if (drag?.id !== event.pointerId) return;
        const {from, target} = drag;
        stopDrag();
        if (target) moveName(from, Array.prototype.indexOf.call(list.children, target));
    });
    list.addEventListener('lostpointercapture', stopDrag);
    list.addEventListener('pointercancel', stopDrag);
    window.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            stopDrag();
            selectRank(null);
        }
    });

    function render() {
        stopDrag();
        selectRank(null);
        rankHelp.hidden = favorites.size < 2;
        count.textContent = favorites.size;
        combined = '';
        for (const button of document.querySelectorAll('.bn-heart')) {
            button.hidden = false;
            button.setAttribute('aria-pressed', favorites.has(button.dataset.link));
        }
        if (shared && !shared.hidden) compareFavorites();
        updateChoices();
        list.replaceChildren();
        for (const [link, name] of favorites) {
            const row = document.createElement('li');
            const rank = document.createElement('button');
            rank.type = 'button';
            rank.className = 'bn-rank';
            rank.textContent = list.children.length + 1;
            rank.disabled = favorites.size < 2;
            rank.setAttribute('aria-label', rankHelp.dataset.rank + ' ' + rank.textContent + ', ' + name);
            rank.setAttribute('aria-describedby', rankHelp.id);
            rank.setAttribute('aria-pressed', 'false');
            const full = (name + ' ' + extra.value).trim();
            const initials = document.createElement('b');
            initials.textContent = full.split(/\s+/).map(word => Array.from(word)[0]).join('').toLocaleUpperCase();
            const profile = document.createElement('a');
            profile.href = link;
            profile.textContent = full;
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'bn-remove';
            remove.textContent = '×';
            remove.setAttribute('aria-label', panel.dataset.remove + ' ' + name);
            remove.addEventListener('click', () => {
                favorites.delete(link);
                save();
                (list.querySelector('.bn-remove') || panel.querySelector('summary')).focus();
            });
            row.append(rank, initials, profile, remove);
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
