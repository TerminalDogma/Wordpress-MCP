(() => {
    function status(partner, selection, affiliate) {
        if (selection === 'exclude') return ['Excluded', false];
        if (partner.availability) return [partner.availability, false];
        if (affiliate && !partner.allowAffiliate) return ['Affiliate links restricted', false];
        if (selection === 'include') return ['Opted in', true];
        return partner.default ? ['Included by default', true] : ['Opt-in required', false];
    }

    const classic = document.querySelector('[data-es-classic]');
    if (classic) {
        const affiliate = classic.querySelector('input[name="evolve_syndication_article[affiliate]"]');
        const cards = Array.from(classic.querySelectorAll('.es-article-partner'));
        classic.addEventListener('change', () => {
            cards.forEach(card => {
                const partner = {
                    default: card.dataset.esDefault === '1',
                    availability: card.dataset.esAvailability,
                    allowAffiliate: card.dataset.esAffiliate === '1',
                };
                const [text, positive] = status(partner, card.querySelector('select').value, affiliate.checked);
                const badge = card.querySelector('.es-badge');
                badge.textContent = text;
                badge.classList.toggle('es-badge--on', positive);
            });
        });
    }

    if (!window.evolveSyndicationArticle) return;
    const { field, partners, choices, savedTerms } = window.evolveSyndicationArticle;
    const { createElement: el } = window.wp.element;
    const { SelectControl, CheckboxControl, TextControl } = window.wp.components;
    const { useSelect, useDispatch } = window.wp.data;
    const { PluginDocumentSettingPanel } = window.wp.editor;
    const options = Object.entries(choices).map(([value, label]) => ({ value, label }));

    function SyndicationPanel() {
        const { data, categories, tags } = useSelect(select => {
            const editor = select('core/editor');
            return {
                data: editor.getEditedPostAttribute(field) || {},
                categories: editor.getEditedPostAttribute('categories') || savedTerms.category,
                tags: editor.getEditedPostAttribute('tags') || savedTerms.post_tag,
            };
        }, []);
        const { editPost } = useDispatch('core/editor');
        const destinations = data.partners || {};

        function setPartner(key, change) {
            editPost({
                [field]: {
                    ...data,
                    partners: { ...destinations, [key]: { ...destinations[key], ...change } },
                },
            });
        }

        const rules = Object.entries(partners).map(([key, partner]) => {
            const selection = destinations[key]?.selection || 'inherit';
            let availability = partner.availability;
            if (!availability && categories.some(id => partner.excludedTerms.category.includes(id))) {
                availability = 'Category excluded';
            }
            if (!availability && tags.some(id => partner.excludedTerms.post_tag.includes(id))) {
                availability = 'Tag excluded';
            }
            const [text, positive] = status({ ...partner, availability }, selection, data.affiliate);
            return el('div', { key, className: 'es-article-partner' },
                el('div', { className: 'es-article-partner-title' },
                    el('strong', {}, partner.label),
                    el('span', { className: 'es-badge' + (positive ? ' es-badge--on' : ''), 'aria-live': 'polite' }, text),
                ),
                el(SelectControl, {
                    label: partner.label, hideLabelFromVision: true, options, value: selection,
                    onChange: value => setPartner(key, { selection: value }),
                }),
                el('p', { className: 'es-help' }, partner.default ? 'The site default includes eligible articles.' : 'The site default requires opt-in.'),
            );
        });

        return el(
            PluginDocumentSettingPanel,
            { name: 'destinations', title: 'Syndication' },
            el('div', { className: 'es-article' },
                el('p', { className: 'es-help' }, 'Choose destinations for this article. Choices apply when the post is saved and meets the feed rules.'),
                el('div', { className: 'es-article-list' }, ...rules),
                el('div', { className: 'es-article-affiliate' },
                    el(CheckboxControl, {
                        label: 'Contains affiliate links',
                        help: 'Feeds that restrict affiliate links will hold this article.',
                        checked: Boolean(data.affiliate),
                        onChange: affiliate => editPost({ [field]: { ...data, affiliate } }),
                    }),
                ),
                el('details', { className: 'es-article-disclosure' },
                    el('summary', {}, 'Existing article IDs'),
                    el('p', { className: 'es-help' }, 'Enter a partner’s existing item ID when migrating an article.'),
                    ...Object.entries(partners).map(([key, partner]) => el(TextControl, {
                        key, label: partner.label + ' article ID', maxLength: 512,
                        value: destinations[key]?.identifier || '',
                        onChange: identifier => setPartner(key, { identifier }),
                    })),
                ),
                el('p', { className: 'es-help' }, 'Use the partner portal to remove a copy that is already live.'),
            ),
        );
    }

    window.wp.plugins.registerPlugin('evolve-syndication-article', { render: SyndicationPanel });
})();
