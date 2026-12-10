(() => {
    const { field, partners, choices } = window.evolveSyndicationArticle;
    const { createElement: el } = window.wp.element;
    const { SelectControl, CheckboxControl, TextControl } = window.wp.components;
    const { useSelect, useDispatch } = window.wp.data;
    const { PluginDocumentSettingPanel } = window.wp.editor;

    function SyndicationPanel() {
        const data = useSelect(select => select('core/editor').getEditedPostAttribute(field) || {}, []);
        const { editPost } = useDispatch('core/editor');
        const destinations = data.partners || {};
        const options = Object.entries(choices).map(([value, label]) => ({ value, label }));

        function setPartner(key, change) {
            editPost({
                [field]: {
                    ...data,
                    partners: { ...destinations, [key]: { ...destinations[key], ...change } },
                },
            });
        }

        return el(
            PluginDocumentSettingPanel,
            { name: 'destinations', title: 'Syndication' },
            el('p', {}, 'These choices apply after the article is saved. Use the partner portal to remove a copy that is already live.'),
            ...Object.entries(partners).map(([key, partner]) => el(SelectControl, {
                key, label: partner.label, help: partner.help, options,
                value: destinations[key]?.selection || 'inherit',
                onChange: selection => setPartner(key, { selection }),
            })),
            el(CheckboxControl, {
                label: 'Contains affiliate links',
                help: 'Destinations without commerce approval will hold this article.',
                checked: Boolean(data.affiliate),
                onChange: affiliate => editPost({ [field]: { ...data, affiliate } }),
            }),
            el('details', {},
                el('summary', {}, 'Existing article IDs'),
                el('p', {}, 'Enter the exact item ID each partner already uses for this story.'),
                ...Object.entries(partners).map(([key, partner]) => el(TextControl, {
                    key, label: partner.label + ' article ID', maxLength: 512,
                    value: destinations[key]?.identifier || '',
                    onChange: identifier => setPartner(key, { identifier }),
                })),
            ),
        );
    }

    window.wp.plugins.registerPlugin('evolve-syndication-article', { render: SyndicationPanel });
})();
