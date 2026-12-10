(() => {
    const editor = document.querySelector('[data-msc-amazon-editor]');
    if (!editor) return;

    const search = editor.querySelector('#msc-amazon-lookup');
    const trigger = editor.querySelector('[data-msc-amazon-search]');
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
        content.append(select);
        card.append(content);
        return card;
    }

    async function lookup() {
        const query = search.value.trim();
        if (query.length < 2 || trigger.disabled) return;
        trigger.disabled = true;
        results.replaceChildren();
        status.textContent = 'Looking up products…';
        try {
            const items = await window.wp.apiFetch({
                path: '/msc/v1/affiliate-items/amazon',
                method: 'POST',
                data: { post: window.mscAffiliateEditor.post, query },
            });
            results.append(...items.map(preview));
            status.textContent = items.length ? 'Review the results and choose the product to use.' : 'Amazon did not return a matching product.';
        } catch (error) {
            status.textContent = error.message || 'Amazon lookup failed.';
        } finally {
            trigger.disabled = false;
        }
    }

    if (search) {
        trigger.addEventListener('click', lookup);
        search.addEventListener('keydown', event => {
            if (event.key === 'Enter') {
                event.preventDefault();
                lookup();
            }
        });
    }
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
