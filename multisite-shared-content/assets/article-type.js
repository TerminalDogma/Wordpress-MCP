(function (wp, types) {
    const { createElement: el } = wp.element;

    function ArticleType() {
        const values = wp.data.useSelect(select => select('core/editor').getEditedPostAttribute('article_type'), []);
        const { editPost } = wp.data.useDispatch('core/editor');
        return el(wp.components.SelectControl, {
            label: 'Article Type',
            options: types,
            value: values?.[0] || types[0]?.value,
            onChange: value => editPost({ article_type: [Number(value)] }),
            __next40pxDefaultSize: true,
            __nextHasNoMarginBottom: true,
        });
    }

    wp.hooks.addFilter('editor.PostTaxonomyType', 'msc/article-type', Original => props =>
        props.slug === 'article_type' ? el(ArticleType) : el(Original, props));
})(window.wp, window.mscArticleTypes);
