(() => {
    const config = window.mscAffiliateEditor;
    const { createElement: el, useEffect, useState } = window.wp.element;
    const { Button, ComboboxControl, Modal, TextControl } = window.wp.components;

    function Items({ selected, update }) {
        const [query, setQuery] = useState('');
        const [results, setResults] = useState([]);
        const [status, setStatus] = useState('');

        useEffect(() => {
            setResults([]);
            setStatus('');
            if (query.trim().length < 2) return;
            const request = new AbortController();
            const timer = window.setTimeout(async () => {
                setStatus('Searching…');
                try {
                    const params = new URLSearchParams({ post: config.post, q: query.trim() });
                    const matches = await window.wp.apiFetch({
                        path: '/msc/v1/affiliate-items/search?' + params,
                        signal: request.signal,
                    });
                    if (request.signal.aborted) return;
                    setResults(matches);
                    setStatus(matches.length ? '' : 'No published affiliate items found.');
                } catch (error) {
                    if (!request.signal.aborted) setStatus(error.message || 'Item search failed.');
                }
            }, 250);
            return () => {
                window.clearTimeout(timer);
                request.abort();
            };
        }, [query]);

        const ids = new Set(selected.map(item => item.id));
        const options = results.filter(item => !ids.has(item.id));

        function move(index, offset) {
            const next = selected.slice();
            [next[index], next[index + offset]] = [next[index + offset], next[index]];
            update(next);
        }

        return el('div', { className: 'msc-affiliate-editor' },
            el('p', {}, 'Use the main editor for the introduction. Add published affiliate items and put them in the order you want.'),
            el(ComboboxControl, {
                label: 'Find published affiliate items',
                help: el('a', { href: config.itemsUrl, target: '_blank', rel: 'noopener' }, 'Open the affiliate item library'),
                options: options.map(item => ({ value: String(item.id), label: item.title })),
                value: null,
                disabled: selected.length >= config.max,
                onFilterValueChange: setQuery,
                onChange: value => {
                    const item = options.find(match => match.id === Number(value));
                    if (item && selected.length < config.max) update([...selected, { ...item, label: '' }]);
                },
            }),
            el('p', { role: 'status' }, status || (selected.length === config.max ? 'This list has 30 items.' : '')),
            selected.length ? el('ol', { className: 'msc-affiliate-selections', 'aria-label': 'Selected list items' },
                ...selected.map((item, index) => el('li', { key: item.id },
                    el('div', { className: 'msc-affiliate-selection-title' },
                        el('span', { className: 'msc-workspace-badge' }, String(index + 1)),
                        el('strong', {}, item.title),
                    ),
                    el(TextControl, {
                        label: 'Pick label for ' + item.title,
                        placeholder: 'Best overall',
                        value: item.label || '',
                        maxLength: 80,
                        onChange: value => update(selected.map(entry => entry.id === item.id ? { ...entry, label: value } : entry)),
                    }),
                    el('div', { className: 'msc-affiliate-selection-actions' },
                        el(Button, { variant: 'secondary', size: 'compact', disabled: index === 0, 'aria-label': 'Move ' + item.title + ' up', onClick: () => move(index, -1) }, 'Move up'),
                        el(Button, { variant: 'secondary', size: 'compact', disabled: index === selected.length - 1, 'aria-label': 'Move ' + item.title + ' down', onClick: () => move(index, 1) }, 'Move down'),
                        el(Button, { variant: 'tertiary', size: 'compact', isDestructive: true, 'aria-label': 'Remove ' + item.title, onClick: () => update(selected.filter(entry => entry.id !== item.id)) }, 'Remove'),
                    ),
                )),
            ) : el('p', { className: 'msc-selection-empty' }, 'No items selected.'),
        );
    }

    const classic = document.getElementById('msc-item-list-editor');
    if (classic) {
        const field = document.getElementById('msc-item-list-entries');
        function ClassicList() {
            const [selected, setSelected] = useState(config.selected);
            return el(Items, { selected, update: entries => {
                field.value = JSON.stringify(entries);
                setSelected(entries);
            } });
        }
        window.wp.element.createRoot(classic).render(el(ClassicList));
        return;
    }

    const { PluginDocumentSettingPanel } = window.wp.editor;
    const { useSelect, useDispatch } = window.wp.data;

    function ListPanel() {
        const [open, setOpen] = useState(false);
        const selected = useSelect(select => select('core/editor').getEditedPostAttribute(config.field) || [], []);
        const { editPost } = useDispatch('core/editor');
        const count = selected.length;

        return el(PluginDocumentSettingPanel, { name: 'item-list', title: 'List items' },
            el('p', {}, count === 1 ? '1 item selected.' : count + ' items selected.'),
            el(Button, { variant: 'secondary', onClick: () => setOpen(true) }, 'Manage list items'),
            open && el(Modal, { title: 'Manage list items', size: 'large', onRequestClose: () => setOpen(false) },
                el(Items, { selected, update: entries => editPost({ [config.field]: entries }) }),
                el(Button, { variant: 'primary', onClick: () => setOpen(false) }, 'Done'),
            ),
        );
    }

    window.wp.plugins.registerPlugin('msc-affiliate-list', { render: ListPanel });
})();
