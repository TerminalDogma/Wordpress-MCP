(function (wp) {
    const { TextareaControl } = wp.components;
    const { useDispatch, useSelect } = wp.data;
    const { PluginDocumentSettingPanel } = wp.editor;
    const { createElement } = wp.element;
    const key = '_comingsoon_catalog_link_exclusions';

    function CatalogLinksPanel() {
        const titles = useSelect((select) => select('core/editor').getEditedPostAttribute('meta')?.[key] || '', []);
        const { editPost } = useDispatch('core/editor');

        return createElement(
            PluginDocumentSettingPanel,
            { name: 'comingsoon-catalog-links', title: 'Automatic Catalog Links' },
            createElement(TextareaControl, {
                label: 'Titles to skip',
                help: 'Enter one catalog title per line. Skipping a title applies to every mention in this article.',
                value: titles,
                onChange: (value) => editPost({ meta: { [key]: value } }),
                rows: 3,
            }),
        );
    }

    wp.plugins.registerPlugin('comingsoon-article-links', { render: CatalogLinksPanel });
})(window.wp);
