(function (wp) {
    const { ComboboxControl, Button } = wp.components;
    const { useSelect, useDispatch } = wp.data;
    const { PluginDocumentSettingPanel } = wp.editor;
    const { createElement: el, useEffect, useState } = wp.element;
    const field = 'msc_article_titles';

    function MentionsPanel() {
        const selected = useSelect(select => select('core/editor').getEditedPostAttribute(field) || [], []);
        const { editPost } = useDispatch('core/editor');
        const [query, setQuery] = useState('');
        const [results, setResults] = useState([]);
        const [status, setStatus] = useState('');

        useEffect(() => {
            setResults([]);
            setStatus('');
            if (query.trim().length < 2) return;
            let request;
            const timer = window.setTimeout(() => {
                request = window.mscLookupFields('article_titles', query)
                    .done(matches => setResults(matches))
                    .fail((xhr, reason) => {
                        if (reason !== 'abort') setStatus('Title search unavailable. Try again.');
                    });
            }, 250);
            return () => {
                window.clearTimeout(timer);
                request?.abort();
            };
        }, [query]);

        const options = results.filter(result => !selected.some(title => title.id === result.id));
        const update = titles => editPost({ [field]: titles });

        return el(PluginDocumentSettingPanel, { name: 'msc-article-mentions', title: 'Media Mentioned' },
            el(ComboboxControl, {
                label: 'Find movies or TV shows',
                help: 'Select published catalog titles to display below the headline.',
                value: null,
                options: options.map(item => ({ value: item.id, label: item.label })),
                onFilterValueChange: setQuery,
                onChange: (id) => {
                    const match = options.find(item => item.id === id);
                    if (match) update([...selected, match]);
                },
            }),
            status && el('p', { role: 'status' }, status),
            el('ul', { className: 'msc-field-picker-selected' },
                selected.map(title => el('li', { key: title.id },
                    el('span', {}, title.label),
                    el(Button, { size: 'compact', label: 'Remove ' + title.label, onClick: () => update(selected.filter(item => item.id !== title.id)) }, '×'),
                )),
            ),
        );
    }

    wp.plugins.registerPlugin('msc-article-mentions', { render: MentionsPanel });
})(window.wp);
