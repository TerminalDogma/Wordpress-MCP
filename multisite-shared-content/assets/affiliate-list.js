(() => {
    const config = window.mscAffiliateEditor;
    const { createElement: el, useEffect, useState } = window.wp.element;
    const { Button, ComboboxControl, TextControl } = window.wp.components;

    function ProductPreview({ item, position, layout = 'expanded' }) {
        const expanded = layout === 'expanded';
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
                    position && el('span', { className: 'msc-shopping-position', 'aria-hidden': true }, position),
                    el('img', {
                        key: item.image, src: item.image, alt: '', loading: 'lazy',
                        onError: event => event.currentTarget.setAttribute('data-unavailable', ''),
                        onLoad: event => event.currentTarget.removeAttribute('data-unavailable'),
                    }),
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
                layout !== 'compact' && item.description && el('p', { className: 'msc-shopping-summary' }, item.description),
                expanded && item.specs?.length ? el('dl', { className: 'msc-shopping-specs' }, ...item.specs.map(spec =>
                    el('div', { key: spec.label }, el('dt', {}, spec.label), el('dd', {}, spec.value))
                )) : null,
                expanded && item.features?.length ? el('ul', { className: 'msc-shopping-features' },
                    ...item.features.map((feature, index) => el('li', { key: index }, feature))
                ) : null,
                expanded && tradeoffs.length ? el('div', { className: 'msc-shopping-tradeoffs' }, ...tradeoffs.map(([key, label]) =>
                    el('section', { key, 'data-kind': key },
                        el('h4', {}, label),
                        el('ul', {}, ...item[key].map((point, index) => el('li', { key: index }, point))),
                    )
                )) : null,
            ),
        ),
        !!item.retailers?.length && el('div', { className: 'msc-shopping-actions' },
            ...item.retailers.map(({ name, logo, amazon }, index) =>
                el('span', { key: index, className: 'msc-shopping-link', 'data-retailer': amazon ? 'amazon' : 'other' },
                    logo ? el('img', { src: logo, alt: name }) : name)),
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

        return el('div', { className: 'msc-affiliate-editor' },
            el('h2', {}, 'Recommended items'),
            el(ComboboxControl, {
                label: 'Find published affiliate items',
                help: el('a', { href: config.itemsUrl, target: '_blank', rel: 'noopener' }, 'Open the affiliate item library'),
                placeholder: 'Search by name or brand',
                options: options.map(item => ({
                    value: String(item.id),
                    label: item.brand && !item.title.toLowerCase().includes(query.trim().toLowerCase())
                        ? item.title + ' · ' + item.brand : item.title,
                })),
                value: null,
                disabled: selected.length >= config.max,
                onFilterValueChange: setQuery,
                onChange: value => {
                    const item = options.find(match => match.id === Number(value));
                    if (item && selected.length < config.max) update([...selected, { ...item, label: '' }]);
                },
            }),
            el('p', { role: 'status' }, status || (selected.length === config.max ? 'This list has 30 items.' : '')),
            el(Selections, { selected, update }),
        );
    }

    function Selections({ selected, update }) {
        const earlier = config.inline ? 'left' : 'up';
        const later = config.inline ? 'right' : 'down';

        function move(index, offset) {
            const next = selected.slice();
            [next[index], next[index + offset]] = [next[index + offset], next[index]];
            update(next);
        }

        return selected.length ? el('ol', { className: 'msc-affiliate-selections', 'aria-label': 'Selected list items' },
            ...selected.map((item, index) => el('li', { key: item.id },
                config.inline
                    ? el('strong', {}, item.title)
                    : el(ProductPreview, { item, position: index + 1 }),
                el(TextControl, {
                    label: 'Pick label for ' + item.title,
                    placeholder: 'Best overall',
                    value: item.label || '',
                    maxLength: 80,
                    onChange: value => update(selected.map(entry => entry.id === item.id ? { ...entry, label: value } : entry)),
                }),
                el('div', { className: 'msc-affiliate-selection-actions' },
                    el(Button, { variant: 'secondary', size: 'compact', disabled: index === 0, 'aria-label': 'Move ' + earlier + ' · ' + item.title, onClick: () => move(index, -1) }, 'Move ' + earlier),
                    el(Button, { variant: 'secondary', size: 'compact', disabled: index === selected.length - 1, 'aria-label': 'Move ' + later + ' · ' + item.title, onClick: () => move(index, 1) }, 'Move ' + later),
                    el(Button, { variant: 'tertiary', size: 'compact', isDestructive: true, 'aria-label': 'Remove ' + item.title, onClick: () => update(selected.filter(entry => entry.id !== item.id)) }, 'Remove'),
                ),
            )),
        ) : el('p', { className: 'msc-selection-empty' }, 'No items selected.');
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

    function useProducts(params, delay = 0) {
        const [result, setResult] = useState({});
        const path = params && '/msc/v1/affiliate-items/library?' + new URLSearchParams({ post: config.post, ...params });
        useEffect(() => {
            if (!path) return;
            const request = new AbortController();
            const timer = window.setTimeout(async () => {
                try {
                    const data = await window.wp.apiFetch({ path, signal: request.signal });
                    if (!request.signal.aborted) setResult({ ...data, path });
                } catch (error) {
                    if (!request.signal.aborted) setResult({ error: error.message || 'Could not load items.', path });
                }
            }, delay);
            return () => {
                window.clearTimeout(timer);
                request.abort();
            };
        }, [path, delay]);
        return result.path === path ? result : { loading: !!path };
    }

    function Library({ selected, update }) {
        const [query, setQuery] = useState('');
        const [page, setPage] = useState(1);
        const { items = [], more, loading, error } = useProducts({ q: query.trim(), page }, query ? 250 : 0);
        return el('div', { className: 'msc-affiliate-library' },
            el(TextControl, {
                type: 'search', label: 'Search affiliate items', placeholder: 'Search by name or brand', value: query, maxLength: 120,
                onChange: value => { setQuery(value); setPage(1); },
            }),
            el('div', { role: 'status' }, error || (loading ? 'Loading items…' : !items.length ? 'No published items found.' : '')),
            el('div', { className: 'msc-affiliate-choices', role: 'group', 'aria-label': 'Published affiliate items' },
                ...items.map(item => {
                    const chosen = selected.some(entry => entry.id === item.id);
                    return el('button', {
                        key: item.id, type: 'button', 'aria-pressed': chosen,
                        disabled: !chosen && selected.length >= config.max,
                        onClick: () => update(chosen ? selected.filter(entry => entry.id !== item.id) : [...selected, item]),
                    },
                    item.image ? el('img', { src: item.image, alt: '' }) : el('span', { className: 'dashicons dashicons-cart', 'aria-hidden': true }),
                    el('span', {}, item.title),
                    el('span', { 'aria-hidden': true }, chosen ? '✓' : '+'));
                }),
            ),
            el('div', { className: 'msc-affiliate-selection-actions' },
                (page > 1 || more) && el(Button, { disabled: page === 1, onClick: () => setPage(page - 1) }, 'Previous items'),
                (page > 1 || more) && el('span', {}, 'Page ' + page),
                (page > 1 || more) && el(Button, { disabled: !more, onClick: () => setPage(page + 1) }, 'Next items'),
                el('a', { href: config.itemsUrl, target: '_blank', rel: 'noopener' }, 'Open Affiliate Items'),
            ),
        );
    }

    function PostCards({ attributes, setAttributes, isSelected }) {
        const { items = [], cardLayout = 'normal' } = attributes;
        const [open, setOpen] = useState(!items.length);
        const ids = items.map(item => item.id).join(',');
        const preview = useProducts(ids ? { include: ids } : null);
        const selected = items.map(entry => {
            const product = preview.items?.find(item => item.id === entry.id);
            return { title: 'Unavailable item', ...product, id: entry.id, label: entry.label || '', available: !!product };
        });
        const cards = selected.filter(item => item.available);
        const retailers = cards.flatMap(item => item.retailers || []);
        const disclosure = [
            retailers.some(link => link.amazon) && config.disclosures.amazon,
            retailers.some(link => !link.amazon) && config.disclosures.other,
        ].filter(Boolean).join(' ');
        const variant = cards.length > 1 ? ' msc-shopping-guide--compare' : cardLayout !== 'expanded' ? ' msc-shopping-guide--strip' : '';
        function update(entries) {
            setAttributes({ items: entries.map(({ id, label }) => ({ id, label: label || '' })) });
        }
        const choosing = !items.length || (isSelected && open);
        return el('div', useBlockProps({ className: 'msc-post-affiliates' }),
            (isSelected || !items.length) && el('div', { className: 'msc-affiliate-editor' },
                el('div', { className: 'msc-affiliate-selection-title' },
                    el('strong', {}, 'Affiliate items · ' + items.length + ' of ' + config.max),
                    el('div', { role: 'group', 'aria-label': 'Card layout' },
                        ...['Compact', 'Normal', 'Expanded'].map(name => el(Button, {
                            key: name, variant: cardLayout === name.toLowerCase() ? 'primary' : 'tertiary',
                            isPressed: cardLayout === name.toLowerCase(),
                            onClick: () => setAttributes({ cardLayout: name.toLowerCase() }),
                        }, name)),
                    ),
                    !!items.length && el(Button, { variant: 'secondary', onClick: () => setOpen(!open) }, open ? 'Done' : 'Choose items'),
                ),
                choosing && el(Library, { selected, update }),
                choosing && !!items.length && !preview.loading && !preview.error && el(Selections, { selected, update }),
            ),
            preview.loading && el('div', { role: 'status' }, 'Loading preview…'),
            preview.error && el('div', { role: 'alert' }, preview.error),
            preview.items && cards.length < items.length && el('div', { role: 'status' }, 'Unavailable items will be hidden. Choose another item or remove them.'),
            !!cards.length && el('div', {
                className: 'msc-shopping-guide msc-shopping-guide--inline' + variant, 'data-layout': cardLayout, 'data-count': cards.length,
            },
            disclosure && el('p', { className: 'msc-shopping-disclosure' }, disclosure),
            cards.length > 1 && el('p', { className: 'msc-shopping-scroll' }, 'Scroll to compare all ' + cards.length + ' items →'),
            el('ul', { className: 'msc-shopping-list' },
                ...cards.map(item => el('li', { key: item.id }, el(ProductPreview, { item, layout: cardLayout }))),
            )),
        );
    }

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
        description: config.inline ? 'Choose up to three products to display side by side.' : 'Arrange products in a shopping guide.',
        keywords: ['amazon', 'products', 'shopping'],
        supports: { html: false, multiple: !!config.inline },
        edit: config.inline ? PostCards : InlineList,
        save: () => null,
    });

    if (config.inline) return;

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
