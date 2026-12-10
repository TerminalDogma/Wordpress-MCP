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
    const postTitle = document.getElementById('title');
    let importTimer;
    let requestVersion = 0;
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
        if (item.description) content.append(element('p', item.description));
        if (item.features.length) {
            const list = element('ul');
            item.features.forEach(feature => list.append(element('li', feature)));
            content.append(list);
        }
        const select = element('button', 'Use this product', 'button');
        select.type = 'button';
        select.addEventListener('click', () => {
            reference.value = item.reference || item.asin;
            if (postTitle && !postTitle.value.trim() && item.draftTitle) {
                postTitle.value = item.draftTitle;
                postTitle.dispatchEvent(new Event('input', { bubbles: true }));
            }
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
        if (item.source === 'google') {
            content.append(element('p', 'Google listing preview. Add your own featured image for the published card.', 'description'));
        }
        if (item.affiliate === false) {
            content.append(element('p', 'Add a site Associates tag or use a full SiteStripe link for the affiliate button.', 'description'));
        }
        content.append(actions);
        card.append(content);
        return card;
    }

    function isUrl(value) {
        return /^https?:\/\//i.test(value);
    }

    async function lookup(source) {
        window.clearTimeout(importTimer);
        const query = search.value.trim();
        if (query.length < 2) {
            status.textContent = 'Enter an Amazon URL, product name, or ASIN.';
            search.focus();
            return;
        }
        if (isUrl(query)) source = 'url';
        const version = ++requestVersion;
        triggers.forEach(button => { button.disabled = true; });
        results.replaceChildren();
        status.textContent = source === 'url' ? 'Loading the product…' : 'Looking up products…';
        try {
            const items = await window.wp.apiFetch({
                path: '/msc/v1/affiliate-items/amazon',
                method: 'POST',
                data: { post: window.mscAffiliateEditor.post, query, source },
            });
            if (version !== requestVersion) return;
            results.append(...items.map(preview));
            if (items[0]?.source === 'link') {
                status.textContent = 'Product link found. Enable Creators API or Google lookup to load more details.';
            } else {
                status.textContent = items.length ? 'Review the results and choose the product to use.' : 'No matching listings. Try another search or open Amazon.';
            }
        } catch (error) {
            if (version === requestVersion) status.textContent = error.message || 'Amazon lookup failed.';
        } finally {
            if (version === requestVersion) triggers.forEach(button => { button.disabled = false; });
        }
    }

    function updateStorefront() {
        const query = search.value.trim();
        if (query) storefrontUrl.searchParams.set('k', query);
        else storefrontUrl.searchParams.delete('k');
        storefront.href = storefrontUrl.href;
    }

    search.addEventListener('input', () => {
        updateStorefront();
        window.clearTimeout(importTimer);
        requestVersion++;
        results.replaceChildren();
        status.textContent = '';
        triggers.forEach(button => { button.disabled = false; });
        if (isUrl(search.value.trim())) importTimer = window.setTimeout(() => lookup('url'), 350);
    });
    updateStorefront();
    triggers.forEach(trigger => trigger.addEventListener('click', () => lookup(trigger.dataset.mscAmazonSearch)));
    search.addEventListener('keydown', event => {
        if (event.key !== 'Enter' || event.isComposing) return;
        event.preventDefault();
        if (isUrl(search.value.trim())) lookup('url');
        else if (triggers.length && !triggers[0].disabled) lookup(triggers[0].dataset.mscAmazonSearch);
        else if (!triggers.length) storefront.click();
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
