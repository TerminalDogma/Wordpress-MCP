(() => {
    const editor = document.querySelector('[data-msc-amazon-editor]');
    if (!editor) return;

    const search = editor.querySelector('#msc-amazon-lookup');
    const triggers = [...editor.querySelectorAll('[data-msc-amazon-search]')];
    const storefront = editor.querySelector('[data-msc-amazon-storefront]');
    const storefrontUrl = new URL(storefront.href);
    const results = editor.querySelector('[data-msc-amazon-results]');
    const status = editor.querySelector('[data-msc-amazon-status]');
    const reference = editor.querySelector('#msc-amazon-reference');
    const shortcode = editor.querySelector('#msc-item-shortcode');
    const copyStatus = editor.querySelector('[data-msc-copy-status]');

    function element(tag, value, className) {
        const node = document.createElement(tag);
        if (value) node.textContent = value;
        if (className) node.className = className;
        return node;
    }

    function preview(item) {
        const card = element('article', '', 'msc-amazon-preview');
        if (item.image) {
            const image = element('img');
            image.src = item.image;
            image.alt = '';
            card.append(image);
        }
        const content = element('div');
        content.append(element('h4', item.title), element('p', [item.brand, item.asin].filter(Boolean).join(' · '), 'description'));
        if (item.features.length) {
            const list = element('ul');
            item.features.forEach(feature => list.append(element('li', feature)));
            content.append(list);
        }
        const select = element('button', 'Use this product', 'button');
        select.type = 'button';
        select.addEventListener('click', () => {
            reference.value = item.asin;
            status.textContent = item.title + ' selected. Save or publish the item to confirm.';
            reference.focus();
        });
        const actions = element('div', '', 'msc-amazon-actions');
        actions.append(select);
        if (item.link) {
            const link = element('a', 'View Amazon listing', 'button');
            link.href = item.link;
            link.target = '_blank';
            link.rel = 'noopener';
            actions.append(link);
        }
        content.append(actions);
        card.append(content);
        return card;
    }

    async function lookup(trigger) {
        const query = search.value.trim();
        if (trigger.disabled) return;
        if (query.length < 2) {
            status.textContent = 'Enter a product name or ASIN.';
            search.focus();
            return;
        }
        const source = trigger.dataset.mscAmazonSearch;
        triggers.forEach(button => { button.disabled = true; });
        results.replaceChildren();
        status.textContent = 'Looking up products…';
        try {
            const items = await window.wp.apiFetch({
                path: '/msc/v1/affiliate-items/amazon',
                method: 'POST',
                data: { post: window.mscAffiliateEditor.post, query, source },
            });
            results.append(...items.map(preview));
            status.textContent = items.length ? 'Review the results and choose the product to use.' : 'No matching listings. Try another search or open Amazon.';
        } catch (error) {
            status.textContent = error.message || 'Amazon lookup failed.';
        } finally {
            triggers.forEach(button => { button.disabled = false; });
        }
    }

    function updateStorefront() {
        const query = search.value.trim();
        if (query) storefrontUrl.searchParams.set('k', query);
        else storefrontUrl.searchParams.delete('k');
        storefront.href = storefrontUrl.href;
    }

    search.addEventListener('input', updateStorefront);
    updateStorefront();
    triggers.forEach(trigger => trigger.addEventListener('click', () => lookup(trigger)));
    search.addEventListener('keydown', event => {
        if (event.key !== 'Enter' || event.isComposing) return;
        event.preventDefault();
        if (triggers.length) lookup(triggers[0]);
        else storefront.click();
    });
    editor.querySelector('[data-msc-copy-shortcode]').addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(shortcode.value);
            copyStatus.textContent = 'Shortcode copied.';
        } catch {
            shortcode.focus();
            shortcode.select();
            copyStatus.textContent = 'Shortcode selected. Copy it from the field.';
        }
    });
})();
