(() => {
    const editor = document.querySelector('[data-msc-amazon-editor]');
    if (!editor) return;

    const input = editor.querySelector('#msc-amazon-lookup');
    const button = editor.querySelector('[data-msc-amazon-search]');
    const reference = editor.querySelector('#msc-amazon-reference');
    const source = editor.querySelector('[data-msc-amazon-source]');
    const title = document.getElementById('title');
    const results = editor.querySelector('[data-msc-amazon-results]');
    const status = editor.querySelector('[data-msc-amazon-status]');
    const image = editor.querySelector('[data-msc-product-image]');
    const noImage = editor.querySelector('[data-msc-image-empty]');
    const link = editor.querySelector('[data-msc-product-link]');
    const fields = [...editor.querySelectorAll('[data-msc-product-field]')];
    const type = editor.querySelector('#msc-product-card-type');
    const specRows = [...editor.querySelectorAll('[data-msc-spec-row]')];
    const profiles = window.mscAffiliateEditor.profiles;
    let timer;
    let request;

    const retailers = editor.querySelector('[data-msc-retailers]');
    const amazonRow = retailers.querySelector('[data-msc-amazon-retailer]');
    const addRetailer = editor.querySelector('[data-msc-add-retailer]');
    let nextIndex = retailers.querySelectorAll('fieldset.msc-retailer').length;
    addRetailer.addEventListener('click', () => {
        const row = editor.querySelector('#msc-new-retailer').content.firstElementChild.cloneNode(true);
        row.querySelectorAll('input').forEach(field => { field.name = field.name.replace('INDEX', nextIndex); });
        nextIndex++;
        retailers.append(row);
        row.querySelector('input').focus();
    });

    retailers.addEventListener('input', event => {
        const url = event.target;
        if (url.type !== 'url') return;
        const open = url.closest('.msc-retailer').querySelector('[data-msc-open-retailer]');
        open.hidden = !url.validity.valid || !url.value.startsWith('https://');
        if (open.hidden) open.removeAttribute('href');
        else open.href = url.value;
    });

    retailers.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        const row = button.closest('.msc-retailer');
        const choose = row.querySelector('[data-msc-choose-logo]');
        const clear = row.querySelector('[data-msc-clear-logo]');
        const logo = row.querySelector('img');
        function updateLogo(id, url) {
            row.querySelector('input[type="hidden"]').value = id;
            clear.hidden = logo.hidden = !url;
            if (url) logo.src = url;
            else logo.removeAttribute('src');
            choose.focus();
        }
        if (button === choose) {
            const picker = window.wp.media({
                title: 'Choose retailer logo', button: { text: 'Use this logo' },
                library: { type: 'image' }, multiple: false,
            });
            picker.on('select', () => {
                const file = picker.state().get('selection').first().toJSON();
                updateLogo(file.id, file.sizes?.medium?.url || file.url);
            });
            picker.open();
        } else if (button === clear) {
            updateLogo(0, '');
        } else if (button.matches('[data-msc-remove-retailer]')) {
            row.remove();
            addRetailer.focus();
        }
    });

    function managed(field) {
        return editor.querySelector('[data-msc-managed="' + field.dataset.mscProductField + '"]');
    }

    function showSpecs(detected = type.dataset.mscDetected) {
        type.dataset.mscDetected = detected;
        type.options[0].textContent = 'Automatic · ' + profiles[detected][0];
        const keys = profiles[type.value || detected][1];
        specRows.forEach(row => { row.hidden = !keys.includes(row.dataset.mscSpecRow); });
    }

    function setDetails(item) {
        const previousAsin = editor.querySelector('[data-msc-detail-display="asin"]').textContent;
        const newProduct = previousAsin !== item.asin;
        reference.value = item.reference || item.asin;
        source.value = item.source || '';
        const importedTitle = item.title || 'Amazon product ' + item.asin;
        if (title && (!title.value.trim() || title.value === 'Amazon product ' + previousAsin)) {
            title.value = item.draftTitle || importedTitle;
            title.dispatchEvent(new Event('input', { bubbles: true }));
        }
        Object.entries({ title: importedTitle, asin: item.asin, market: item.market }).forEach(([key, value]) => {
            editor.querySelector('[data-msc-detail-display="' + key + '"]').textContent = value || '—';
        });
        fields.forEach(field => {
            const mode = managed(field);
            if (mode.value === '0' && !newProduct) return;
            const value = item[field.dataset.mscProductField];
            field.value = Array.isArray(value) ? value.join('\n') : (value || '');
            mode.value = '1';
        });
        specRows.forEach(row => {
            const mode = row.querySelector('input[type="hidden"]');
            if (mode.value === '0' && !newProduct) return;
            row.querySelector('[data-msc-spec-field]').value = item.facts?.[row.dataset.mscSpecRow] || '';
            mode.value = '1';
        });
        showSpecs(item.profile || 'general');
        if (item.image) image.src = item.image;
        else image.removeAttribute('src');
        image.hidden = !item.image;
        noImage.hidden = Boolean(item.image);
        if (item.link) link.href = item.link;
        link.hidden = !item.link;
        link.textContent = item.affiliate ? 'Open affiliate link' : 'Open product listing';
        const destination = amazonRow.querySelector('[data-msc-amazon-url]');
        destination.textContent = item.link || '';
        if (item.link) destination.href = item.link;
        else destination.removeAttribute('href');
        amazonRow.querySelector('[data-msc-amazon-tracking]').textContent = item.affiliate ? 'Affiliate link' : 'Untagged listing · No public button';
        amazonRow.hidden = !item.link;
        const message = [item.notice];
        if (!item.image) message.push('No photo found for this listing.');
        if (item.affiliate === false) message.push('Set an Associates tag or paste a SiteStripe link to enable the affiliate button.');
        message.push('Review the product details, then save or publish.');
        status.textContent = message.filter(Boolean).join(' ');
        results.replaceChildren();
    }

    function showResults(items) {
        const list = document.createElement('ul');
        items.forEach(item => {
            const row = document.createElement('li');
            const select = document.createElement('button');
            select.type = 'button';
            select.className = 'button';
            select.textContent = item.title + ' · ' + item.asin;
            select.addEventListener('click', () => {
                input.value = item.link;
                lookup();
            });
            row.append(select);
            list.append(row);
        });
        results.replaceChildren(list);
        status.textContent = items.length ? 'Choose a product to fill its details.' : 'No matching listings. Try pasting the product page URL.';
    }

    function isUrl(value) {
        return /^https?:\/\//i.test(value);
    }

    async function lookup() {
        window.clearTimeout(timer);
        const query = input.value.trim();
        if (query.length < 2) {
            status.textContent = 'Paste an Amazon product link or enter a product name.';
            input.focus();
            return;
        }
        request?.abort();
        const pending = new AbortController();
        request = pending;
        const kind = isUrl(query) ? 'url' : button.dataset.mscAmazonSearch;
        button.disabled = true;
        results.replaceChildren();
        status.textContent = 'Looking up the product…';
        try {
            const items = await window.wp.apiFetch({
                path: '/msc/v1/affiliate-items/amazon',
                method: 'POST',
                signal: pending.signal,
                data: { post: window.mscAffiliateEditor.post, query, source: kind },
            });
            if (pending.signal.aborted) return;
            if (kind === 'url' && items.length === 1) setDetails(items[0]);
            else showResults(items);
        } catch (error) {
            if (!pending.signal.aborted) status.textContent = error.message || 'Product lookup failed.';
        } finally {
            if (request === pending) button.disabled = false;
        }
    }

    input.addEventListener('input', () => {
        request?.abort();
        window.clearTimeout(timer);
        results.replaceChildren();
        button.disabled = false;
        status.textContent = '';
        if (isUrl(input.value.trim())) timer = window.setTimeout(lookup, 350);
    });
    input.addEventListener('keydown', event => {
        if (event.key !== 'Enter' || event.isComposing) return;
        event.preventDefault();
        lookup();
    });
    button.addEventListener('click', lookup);
    fields.forEach(field => field.addEventListener('input', () => { managed(field).value = '0'; }));
    type.addEventListener('change', () => showSpecs());
    specRows.forEach(row => row.querySelector('[data-msc-spec-field]').addEventListener('input', () => {
        row.querySelector('input[type="hidden"]').value = '0';
    }));
    showSpecs();

    const reviewPicker = editor.querySelector('[data-msc-affiliate-review]');
    if (reviewPicker) {
        const query = reviewPicker.querySelector('input[type="search"]');
        const value = reviewPicker.querySelector('input[type="hidden"]');
        const selection = reviewPicker.querySelector('[data-msc-review-selection]');
        const reset = reviewPicker.querySelector('[data-msc-review-reset]');
        const matches = reviewPicker.querySelector('[data-msc-review-results]');
        const message = reviewPicker.querySelector('[data-msc-review-status]');
        let pending;
        let reviewRequest;

        function chooseReview(id, title) {
            value.value = id;
            selection.textContent = title;
            reset.hidden = id === '0';
            query.value = '';
            matches.replaceChildren();
            query.focus();
        }

        query.addEventListener('keydown', event => {
            if (event.key === 'Enter' && !event.isComposing) event.preventDefault();
        });
        query.addEventListener('input', () => {
            window.clearTimeout(pending);
            reviewRequest?.abort();
            matches.replaceChildren();
            message.textContent = '';
            const name = query.value.trim();
            if (name.length < 2) return;
            const request = new AbortController();
            reviewRequest = request;
            pending = window.setTimeout(async () => {
                try {
                    const params = new URLSearchParams({ post: window.mscAffiliateEditor.post, q: name });
                    const reviews = await window.wp.apiFetch({
                        path: '/msc/v1/affiliate-items/reviews?' + params.toString(),
                        signal: request.signal,
                    });
                    if (request.signal.aborted) return;
                    message.textContent = reviews.length ? '' : 'No matching published reviews.';
                    for (const review of reviews) {
                        const row = document.createElement('li');
                        const choose = document.createElement('button');
                        choose.type = 'button';
                        choose.className = 'button';
                        choose.textContent = review.title;
                        choose.addEventListener('click', () => chooseReview(String(review.id), review.title));
                        row.append(choose);
                        matches.append(row);
                    }
                } catch (error) {
                    if (!request.signal.aborted) message.textContent = error.message || 'Review search failed.';
                }
            }, 250);
        });

        reset.addEventListener('click', () => chooseReview('0', 'Automatic'));
    }

    editor.querySelector('[data-msc-copy-shortcode]').addEventListener('click', async () => {
        const shortcode = editor.querySelector('#msc-item-shortcode');
        const copyStatus = editor.querySelector('[data-msc-copy-status]');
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
