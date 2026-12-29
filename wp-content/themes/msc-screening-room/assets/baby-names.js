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
    const buttons = document.querySelectorAll('.bn-heart');
    const extra = panel.querySelector('input');
    const list = panel.querySelector('ul');
    const count = panel.querySelector('summary span');
    let favorites = new Map();

    function load() {
        try {
            const entries = JSON.parse(localStorage.getItem(key) || '[]');
            favorites = new Map(entries.filter(([link, name]) =>
                typeof name === 'string' && typeof link === 'string' &&
                link.startsWith(panel.dataset.directory.replace(/\/$/, '') + '/')
            ));
        } catch { /* Keep the list usable in memory when storage is blocked. */ }
    }

    function render() {
        count.textContent = favorites.size;
        for (const button of buttons) {
            button.hidden = false;
            button.setAttribute('aria-pressed', favorites.has(button.dataset.link));
        }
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

    for (const button of buttons) {
        button.addEventListener('click', () => {
            const {link, name} = button.dataset;
            if (favorites.has(link)) favorites.delete(link);
            else favorites.set(link, name);
            save();
        });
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
