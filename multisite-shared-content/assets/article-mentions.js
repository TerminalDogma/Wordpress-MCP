(function (wp) {
    const { ComboboxControl } = wp.components;
    const { useSelect, useDispatch } = wp.data;
    const { PluginDocumentSettingPanel } = wp.editor;
    const { createElement: el, useEffect, useRef, useState } = wp.element;
    const field = 'msc_article_titles';

    function MentionsPanel() {
        const selected = useSelect(select => select('core/editor').getEditedPostAttribute(field) || [], []);
        const { editPost } = useDispatch('core/editor');
        const search = useRef(null);
        const [query, setQuery] = useState('');
        const [results, setResults] = useState([]);
        const [status, setStatus] = useState('');

        useEffect(() => {
            setResults([]);
            setStatus('');
            if (query.trim().length < 2) return;
            let request;
            const timer = window.setTimeout(() => {
                setStatus('Searching…');
                request = window.mscLookupFields('article_titles', query)
                    .done(matches => {
                        setResults(matches);
                        setStatus(matches.length ? '' : 'No matching titles.');
                    })
                    .fail((xhr, reason) => {
                        if (reason !== 'abort') setStatus('Title search unavailable. Try again.');
                    });
            }, 250);
            return () => {
                window.clearTimeout(timer);
                request?.abort();
            };
        }, [query]);

        const ids = new Set(selected.map(item => item.id));
        const options = results.filter(result => !ids.has(result.id));
        const update = titles => editPost({ [field]: titles });

        return el(PluginDocumentSettingPanel, { name: 'msc-article-mentions', title: 'Media Mentioned' },
            el('div', { className: 'msc-article-mentions' },
                el('div', { ref: search }, el(ComboboxControl, {
                    label: 'Find movies or TV shows',
                    help: 'Published catalog titles appear below the article headline.',
                    value: null,
                    options: options.map(item => ({ value: item.id, label: item.label })),
                    onFilterValueChange: setQuery,
                    onChange: id => {
                        const match = options.find(item => item.id === id);
                        if (match) update([...selected, match]);
                    },
                })),
                el('p', { className: 'msc-picker-status description', role: 'status' }, status),
                selected.length ? el('ul', { className: 'msc-field-picker-selected', 'aria-label': 'Selected titles' },
                    selected.map(item => {
                        const title = item.title || item.label;
                        const meta = [item.type, item.year].filter(Boolean).join(' · ');
                        return el('li', { key: item.id },
                            el('span', { className: 'msc-selection-copy' },
                                el('strong', { className: 'msc-selection-title' }, title),
                                meta && el('span', { className: 'msc-selection-meta' }, meta),
                            ),
                            el('button', {
                                type: 'button', className: 'msc-chip-remove',
                                'aria-label': 'Remove ' + title,
                                onClick: () => {
                                    update(selected.filter(choice => choice.id !== item.id));
                                    search.current?.querySelector('input')?.focus();
                                },
                            }, '×'),
                        );
                    }),
                ) : el('p', { className: 'msc-selection-empty' }, 'No titles selected.'),
            ),
        );
    }

    wp.plugins.registerPlugin('msc-article-mentions', { render: MentionsPanel });
})(window.wp);
