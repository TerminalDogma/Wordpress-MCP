(() => {
    const config = window.mscAffiliateEditor;
    const { createElement: el, useEffect, useState } = window.wp.element;
    const { Button, ComboboxControl, TextControl } = window.wp.components;

    function ProductPreview({ item, position }) {
        const profile = item.profile || 'general';
        const tradeoffs = [['pros', 'Pros'], ['cons', 'Cons']].filter(([key]) => item[key]?.length);
        return el('article', {
            className: 'msc-shopping-card msc-inline-item-preview' + (item.image ? '' : ' msc-shopping-card--text'),
            'data-profile': profile,
        },
        item.label && el('div', { className: 'msc-shopping-header' },
            el('span', { className: 'msc-shopping-pick' }, item.label),
        ),
        el('div', { className: 'msc-shopping-body' },
            (item.image || item.review) && el('div', { className: 'msc-shopping-media' },
                item.image && el('div', { className: 'msc-shopping-image' },
                    el('span', { className: 'msc-shopping-position', 'aria-hidden': true }, position),
                    el('img', { src: item.image, alt: '', loading: 'lazy' }),
                ),
                item.review && el('div', { className: 'msc-shopping-review', 'data-award': item.review.award || '' },
                    item.review.score && el('span', { className: 'msc-shopping-review-rating' },
                        el('strong', {}, item.review.score),
                        item.review.award && el('span', { className: 'msc-shopping-medal' }, item.review.award),
                    ),
                    el('span', { className: 'msc-shopping-review-cta' }, 'Read our review', el('span', { 'aria-hidden': true }, '→')),
                ),
            ),
            el('div', { className: 'msc-shopping-copy' },
                el('h3', { className: 'msc-shopping-title' }, item.title),
                item.brand && el('p', { className: 'msc-shopping-brand' }, item.brand),
                item.specs?.length ? el('dl', { className: 'msc-shopping-specs' }, ...item.specs.map(spec =>
                    el('div', { key: spec.label }, el('dt', {}, spec.label), el('dd', {}, spec.value))
                )) : null,
                item.description && el('p', { className: 'msc-shopping-summary' }, item.description),
                item.features?.length ? el('ul', { className: 'msc-shopping-features' },
                    ...item.features.map((feature, index) => el('li', { key: index }, feature))
                ) : null,
                tradeoffs.length ? el('div', { className: 'msc-shopping-tradeoffs' }, ...tradeoffs.map(([key, label]) =>
                    el('section', { key, 'data-kind': key },
                        el('h4', {}, label),
                        el('ul', {}, ...item[key].map((point, index) => el('li', { key: index }, point))),
                    )
                )) : null,
            ),
        ),
        item.affiliate && el('div', { className: 'msc-shopping-actions' },
            el('span', { className: 'msc-shopping-link' }, 'Check on Amazon ↗'),
        ));
    }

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
            el('h2', {}, 'Recommended items'),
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
                    el(ProductPreview, { item, position: index + 1 }),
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

    const { useSelect, useDispatch } = window.wp.data;
    const { useBlockProps } = window.wp.blockEditor;
    const { createBlock, registerBlockType } = window.wp.blocks;

    function InlineList() {
        const selected = useSelect(select => select('core/editor').getEditedPostAttribute(config.field) || [], []);
        const { editPost } = useDispatch('core/editor');
        return el('div', useBlockProps({ className: 'msc-inline-affiliate-list' }),
            el(Items, { selected, update: entries => editPost({ [config.field]: entries }) }),
        );
    }

    registerBlockType(config.block, {
        apiVersion: 3,
        title: 'Affiliate items',
        category: 'widgets',
        icon: 'list-view',
        supports: { html: false, multiple: false },
        edit: InlineList,
        save: () => null,
    });

    function findLists(blocks) {
        return blocks.flatMap(block => block.name === config.block
            ? [block.clientId] : findLists(block.innerBlocks || []));
    }

    function PlaceExistingList() {
        const { useRef } = window.wp.element;
        const checked = useRef(false);
        const ready = useSelect(select => Number(select('core/editor').getCurrentPostId()) === config.post, []);
        const blocks = useSelect(select => select('core/block-editor').getBlocks(), []);
        const { insertBlocks, removeBlocks } = useDispatch('core/block-editor');
        useEffect(() => {
            if (!ready || checked.current || !blocks.length) return;
            checked.current = true;
            const lists = findLists(blocks);
            if (lists.length > 1) {
                removeBlocks(lists.slice(1), false);
            } else if (!lists.length && config.insertIntoExisting) {
                // WordPress supplies the template on empty posts. Only place a block after a legacy body is loaded.
                insertBlocks([createBlock(config.block)], blocks.length, undefined, false);
            }
        }, [ready, blocks, insertBlocks, removeBlocks]);
        return null;
    }

    window.wp.plugins.registerPlugin('msc-affiliate-list', { render: PlaceExistingList });
})();
