(function (wp) {
    const { createElement: el, useEffect, useState } = wp.element;

    function Entry({ item }) {
        const showStatus = ['Updated', 'Revision restored', 'Restored from trash', 'Ranking refreshed'].includes(item.action);
        return el('li', { className: 'msc-history-event', 'data-action': item.action },
            el('div', { className: 'msc-history-heading' },
                el('strong', null, item.action),
                showStatus && el('span', null, item.status)
            ),
            el('div', { className: 'msc-history-actor' }, item.actor),
            el('time', { dateTime: item.datetime }, item.time)
        );
    }

    function History({ id, saving }) {
        const [items, setItems] = useState([]);
        const [cursor, setCursor] = useState('');
        const [next, setNext] = useState('');
        const [loading, setLoading] = useState(true);
        const [error, setError] = useState(false);
        const [attempt, setAttempt] = useState(0);

        useEffect(() => {
            if (saving) {
                setCursor('');
                return;
            }
            let current = true;
            setLoading(true);
            setError(false);
            wp.apiFetch({ path: '/msc/v1/publication-history/' + id + '?cursor=' + encodeURIComponent(cursor) })
                .then(({ entries, next }) => {
                    if (!current) return;
                    setItems(previous => cursor ? previous.concat(entries) : entries);
                    setNext(next);
                    setLoading(false);
                })
                .catch(() => {
                    if (!current) return;
                    setError(true);
                    setLoading(false);
                });
            return () => { current = false; };
        }, [id, saving, cursor, attempt]);

        const start = items.findIndex(item => !item.status);
        const group = (rows, name) => rows.length > 0 && el('ol', { 'aria-label': name },
            rows.map((item, key) => el(Entry, { item, key }))
        );
        return el('div', { className: 'msc-history', 'aria-busy': loading },
            group(start < 0 ? items : items.slice(0, start), 'Publication events'),
            start >= 0 && el('p', null, 'Earlier WordPress revisions don’t include publication status.'),
            start >= 0 && group(items.slice(start), 'Earlier revisions'),
            el('div', { role: 'status' }, loading ? 'Loading history…' : error ? 'Could not load publication history.'
                : !items.length ? 'No recorded changes yet. The next save will appear here.' : ''),
            error && el('button', { type: 'button', className: 'button', onClick: () => setAttempt(attempt + 1) }, 'Try again'),
            next && !error && el('button', {
                type: 'button', className: 'button', disabled: loading || saving, onClick: () => setCursor(next)
            }, next.startsWith('r') ? 'Show earlier revisions' : 'Show older changes')
        );
    }

    const classic = document.getElementById('msc-history-classic');
    if (classic) {
        wp.element.createRoot(classic).render(el(History, { id: classic.dataset.post }));
        return;
    }

    function Panel() {
        const { id, saving } = wp.data.useSelect(select => {
            const editor = select('core/editor');
            return { id: editor.getCurrentPostId(), saving: editor.isSavingPost() && !editor.isAutosavingPost() };
        }, []);
        return id ? el(wp.editor.PluginDocumentSettingPanel,
            { name: 'publication-history', title: 'Publication History' },
            el(History, { key: id, id, saving })
        ) : null;
    }

    wp.plugins.registerPlugin('msc-publication-history', { render: Panel });
})(window.wp);
