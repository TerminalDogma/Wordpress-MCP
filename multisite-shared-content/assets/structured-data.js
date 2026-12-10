(() => {
    const labels = new Map(Object.entries({
        '@id': 'Identifier', '@type': 'Schema type', '@context': 'Schema vocabulary',
        NewsArticle: 'News article', BlogPosting: 'Blog post', WebPage: 'Web page',
        WebSite: 'Website', ImageObject: 'Image', BreadcrumbList: 'Breadcrumbs',
        headline: 'Headline', description: 'Description', name: 'Name',
        datePublished: 'Date published', dateModified: 'Date updated',
        author: 'Author', director: 'Director', actor: 'Cast', musicBy: 'Music by',
        contentRating: 'Content rating', duration: 'Duration', inLanguage: 'Language',
        image: 'Image', primaryImageOfPage: 'Main image', thumbnailUrl: 'Thumbnail URL',
        url: 'URL', sameAs: 'Related links', isPartOf: 'Part of',
        reviewRating: 'Review rating', ratingValue: 'Score', itemListElement: 'Items',
    }));
    const mainFields = [
        'headline', 'name', 'description', 'datePublished', 'dateModified', 'author', 'publisher',
        'genre', 'duration', 'contentRating', 'director', 'actor', 'image', 'url',
    ];

    // PHP can retain integers beyond JavaScript's safe range. Exact tokens stay numbers when saved.
    class ExactInteger {
        constructor(text) {
            this.text = text;
        }
    }

    function isObject(value) {
        return value !== null && typeof value === 'object' && !(value instanceof ExactInteger);
    }

    function decode(text, integers = []) {
        if (!text) return null;
        const value = JSON.parse(text);
        integers.forEach(([path, token]) => {
            const parent = path.slice(0, -1).reduce((record, key) => record[key], value);
            parent[path[path.length - 1]] = new ExactInteger(token);
        });
        return value;
    }

    function encode(value) {
        if (value instanceof ExactInteger) return value.text;
        if (Array.isArray(value)) return '[' + value.map(encode).join(',') + ']';
        if (isObject(value)) {
            return '{' + Object.entries(value).map(([key, child]) => JSON.stringify(key) + ':' + encode(child)).join(',') + '}';
        }
        return JSON.stringify(value);
    }

    function clone(value) {
        if (Array.isArray(value)) return value.map(clone);
        if (isObject(value)) return Object.fromEntries(Object.entries(value).map(([key, child]) => [key, clone(child)]));
        return value;
    }

    function element(tag, text, className) {
        const item = document.createElement(tag);
        if (text) item.textContent = text;
        if (className) item.className = className;
        return item;
    }

    function button(text, action) {
        const control = element('button', text, 'button button-small');
        control.type = 'button';
        control.addEventListener('click', action);
        return control;
    }

    function label(key) {
        if (labels.has(key)) return labels.get(key);
        const words = key.replace(/([a-z0-9])([A-Z])/g, '$1 $2').replace(/[_-]+/g, ' ');
        return words.charAt(0).toUpperCase() + words.slice(1);
    }

    function typeName(value) {
        const types = [].concat(value ?? []).filter(type => typeof type === 'string');
        return types.map(label).join(' / ') || 'Related record';
    }

    function title(record) {
        return [record?.headline, record?.name, record?.caption].find(value => typeof value === 'string' && value.trim()) || '';
    }

    function rank(record) {
        const types = [].concat(record?.['@type'] ?? []);
        if (types.some(type => typeof type === 'string' && /Article$|Posting$|^(Movie|TVSeries|TVEpisode|VideoGame|Review)$/.test(type))) return 0;
        if (types.includes('WebPage')) return 1;
        return 2;
    }

    function readScalar(value, key) {
        if (key === 'duration' && typeof value === 'string') {
            const duration = value.match(/^PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?$/);
            if (duration) {
                const parts = duration.slice(1).map((part, index) => part && part + ' ' + ['hr', 'min', 'sec'][index]).filter(Boolean);
                if (parts.length) return parts.join(' ');
            }
        }
        if (value instanceof ExactInteger) return value.text;
        if (typeof value === 'boolean') return value ? 'Yes' : 'No';
        if (value === null || value === '') return 'No value';
        return String(value);
    }

    function renderRecords(container, graph, editing, change, openGroups) {
        const indexed = new Map(graph.filter(isObject).map(record => [record['@id'], record]));
        let fieldIndex = 0;

        function group(value, heading, defaultOpen = false) {
            const section = element('details', '', 'msc-schema-group');
            section.open = openGroups.get(value) ?? defaultOpen;
            section.addEventListener('toggle', () => openGroups.set(value, section.open));
            section.append(element('summary', heading));
            return section;
        }

        function control(value, write, name, id) {
            if (value === null) return element('em', 'No value');
            const field = typeof value === 'string' && (name === 'description' || value.length > 120)
                ? element('textarea') : element('input');
            field.id = id;
            if (field.tagName === 'TEXTAREA') field.rows = 3;
            const integer = value instanceof ExactInteger;
            if (typeof value === 'boolean') {
                field.type = 'checkbox';
                field.checked = value;
            } else {
                field.value = integer ? value.text : String(value);
                if (typeof value === 'number' || integer) field.inputMode = 'decimal';
            }
            field.addEventListener('input', () => {
                if (field.type === 'checkbox') {
                    write(field.checked);
                } else if (typeof value === 'number' || integer) {
                    const token = field.value.trim();
                    const valid = /^-?(?:0|[1-9]\d*)(?:\.\d+)?(?:e[+-]?\d+)?$/i.test(token) && Number.isFinite(Number(token));
                    const exact = /^-?\d+$/.test(token) && !Number.isSafeInteger(Number(token));
                    const fits = !exact || (BigInt(token) >= -9223372036854775808n && BigInt(token) <= 9223372036854775807n);
                    field.setCustomValidity(valid && fits ? '' : 'Enter a valid number.');
                    if (valid && fits) write(exact ? new ExactInteger(token) : Number(token));
                } else {
                    write(field.value);
                }
            });
            return field;
        }

        function addField(value) {
            const list = Array.isArray(value);
            const section = element('details', '', 'msc-schema-add-field');
            section.append(element('summary', list ? 'Add an item' : 'Add a field'));
            const row = element('div', '', 'msc-schema-actions');
            const key = element('input');
            key.placeholder = 'e.g. datePublished';
            key.setAttribute('aria-label', 'Schema field name');
            const types = element('select');
            types.setAttribute('aria-label', 'Field format');
            const examples = [ ['Text', ''], ['Number', 0], ['Yes or no', false], ['Group', {}], ['List', []] ];
            examples.forEach(([name], index) => {
                const option = element('option', name);
                option.value = index;
                types.append(option);
            });
            row.append(...(list ? [] : [key]), types, button(list ? 'Add item' : 'Add field', () => {
                const name = key.value.trim();
                if (!list && (!/^[A-Za-z@][A-Za-z0-9_:@.-]*$/.test(name) || Object.prototype.hasOwnProperty.call(value, name))) {
                    key.setCustomValidity('Enter a unique schema field name.');
                    key.reportValidity();
                    return;
                }
                const item = clone(examples[Number(types.value)][1]);
                if (list) value.push(item);
                else Object.defineProperty(value, name, { value: item, writable: true, enumerable: true, configurable: true });
                change();
            }));
            key.addEventListener('input', () => key.setCustomValidity(''));
            section.append(row);
            return section;
        }

        function fields(value) {
            const section = element('div', '', 'msc-schema-fields');
            const list = Array.isArray(value);
            const keys = Object.keys(value);
            if (!list) {
                const priority = key => mainFields.includes(key) ? mainFields.indexOf(key) : key.startsWith('@') ? 101 : 100;
                keys.sort((left, right) => priority(left) - priority(right));
            }
            const technical = element('details', '', 'msc-schema-technical');
            technical.append(element('summary', 'Technical details'));
            keys.forEach(key => {
                const data = value[key];
                const row = element('div', '', 'msc-schema-field');
                const fieldLabel = list ? 'Item ' + (Number(key) + 1) : label(key);
                if (isObject(data)) {
                    const linked = Object.keys(data).length === 1 && indexed.get(data['@id']);
                    const name = title(data) || title(linked) || (linked ? typeName(linked['@type']) : '');
                    if (linked && !editing) {
                        row.append(element('strong', fieldLabel), element('span', name || data['@id']));
                    } else {
                        const heading = fieldLabel + (name ? ' · ' + name : '');
                        const nested = group(data, heading);
                        nested.append(fields(data));
                        row.classList.add('msc-schema-nested');
                        row.append(nested);
                    }
                } else if (editing && data !== null) {
                    const id = 'msc-schema-field-' + (++fieldIndex);
                    const caption = element('label', fieldLabel);
                    caption.htmlFor = id;
                    row.append(caption, control(data, next => { value[key] = next; }, key, id));
                } else {
                    row.append(element('strong', fieldLabel), element('span', readScalar(data, key)));
                }
                if (editing) {
                    const remove = button('Remove', () => {
                        if (list) value.splice(Number(key), 1);
                        else delete value[key];
                        change();
                    });
                    remove.setAttribute('aria-label', 'Remove ' + fieldLabel);
                    row.append(remove);
                }
                (key.startsWith('@') ? technical : section).append(row);
            });
            if (technical.childElementCount > 1) section.append(technical);
            if (!keys.length) section.append(element('p', list ? 'No items.' : 'No fields.'));
            if (editing) section.append(addField(value));
            return section;
        }

        container.replaceChildren();
        graph.map((record, index) => ({ record, index }))
            .sort((left, right) => rank(left.record) - rank(right.record))
            .forEach(({ record, index }, order) => {
                if (!isObject(record)) return;
                const name = title(record);
                const section = group(record, typeName(record['@type']) + (name ? ' · ' + name : ''), order === 0);
                section.classList.add('msc-schema-record');
                section.append(fields(record));
                if (editing && graph.length > 1) {
                    section.append(button('Remove record', () => {
                        graph.splice(index, 1);
                        change();
                    }));
                }
                container.append(section);
            });
    }

    function bind(panel) {
        const path = panel.dataset.mscSchemaPath;
        const status = panel.querySelector('[data-schema-status]');
        const controls = panel.querySelector('[data-schema-controls]');
        const retry = panel.querySelector('[data-schema-retry]');
        const records = panel.querySelector('[data-schema-records]');
        const add = panel.querySelector('[data-schema-add]');
        const edit = panel.querySelector('[data-schema-edit]');
        const save = panel.querySelector('[data-schema-save]');
        const cancel = panel.querySelector('[data-schema-cancel]');
        const switchView = panel.querySelector('[data-schema-switch]');
        const reset = panel.querySelector('[data-schema-reset]');
        const openGroups = new WeakMap();
        const maxBytes = Number(panel.dataset.maxBytes);
        let generated = null;
        let override = null;
        let draft = null;
        let showDefaults = false;
        let active = false;
        let loaded = false;
        let busy = false;
        let message = '';

        function showStatus(text) {
            status.textContent = text || message || (showDefaults ? 'Yoast defaults for the saved post.' :
                override ? 'Custom values for this site.' : 'Automatic values from Yoast.');
        }

        function showButtons() {
            edit.hidden = Boolean(draft) || showDefaults;
            save.hidden = cancel.hidden = !draft;
            switchView.hidden = !generated || !override || Boolean(draft);
            reset.hidden = !override || Boolean(draft) || showDefaults;
            edit.disabled = !active || busy;
            [save, cancel, switchView, reset].forEach(control => { control.disabled = busy; });
            records.inert = add.inert = busy;
            switchView.textContent = showDefaults ? 'View current values' : 'View Yoast defaults';
        }

        function render() {
            showButtons();
            const documentData = draft || (showDefaults ? generated : override || generated);
            const nodes = documentData?.['@graph'];
            const graph = Array.isArray(nodes) ? nodes : [];
            const refresh = () => {
                render();
                records.querySelector('details[open] summary')?.focus({ preventScroll: true });
            };
            renderRecords(records, graph, Boolean(draft), refresh, openGroups);
            add.replaceChildren();
            if (!graph.length && !draft) records.append(element('p', 'No structured data records to show.'));
            if (draft) {
                const row = element('div', '', 'msc-schema-actions');
                const type = element('input');
                type.placeholder = 'e.g. Movie';
                type.setAttribute('aria-label', 'New record schema type');
                row.append(type, button('Add record', () => {
                    const value = type.value.trim();
                    if (!/^[A-Za-z][\w:./-]*$/.test(value)) {
                        type.setCustomValidity('Enter a schema type, such as Movie or NewsArticle.');
                        type.reportValidity();
                        return;
                    }
                    const record = { '@type': value };
                    graph.push(record);
                    openGroups.set(record, true);
                    render();
                    records.querySelector('.msc-schema-record:last-child summary')?.focus();
                }));
                type.addEventListener('input', () => type.setCustomValidity(''));
                add.append(row);
            }
        }

        async function load() {
            if (loaded || busy) return;
            busy = true;
            retry.hidden = true;
            showStatus('Loading structured data…');
            try {
                const data = await window.wp.apiFetch({ path });
                generated = decode(data.generated, data.generated_integers);
                override = decode(data.override, data.override_integers);
                active = data.active;
                message = data.message;
                controls.hidden = !active && !override;
                loaded = true;
                showStatus();
                render();
            } catch (error) {
                showStatus(error.message || 'Structured data could not be loaded.');
                retry.hidden = false;
            } finally {
                busy = false;
                showButtons();
            }
        }

        async function persist(method) {
            if (busy) return;
            const request = { path, method };
            if (method === 'PUT') {
                const invalid = records.querySelector(':invalid');
                if (invalid) {
                    invalid.reportValidity();
                    return;
                }
                if (!draft['@graph'].length) {
                    showStatus('Add at least one record before saving.');
                    return;
                }
                const snapshot = encode(draft);
                if (snapshot === encode(override || generated)) {
                    showStatus('There are no changes to save.');
                    return;
                }
                if (new Blob([snapshot]).size > maxBytes) {
                    showStatus('This structured data is too large to save. Remove any fields or records you do not need.');
                    return;
                }
                request.data = { document: snapshot };
            }
            busy = true;
            showButtons();
            showStatus(method === 'PUT' ? 'Saving changes…' : 'Restoring Yoast defaults…');
            try {
                await window.wp.apiFetch(request);
                override = method === 'PUT' ? draft : null;
                draft = null;
                showDefaults = false;
                render();
                showStatus(override ? 'Custom values saved for this site.' : 'Yoast defaults restored.');
            } catch (error) {
                showStatus(error.message || 'The changes could not be saved.');
            } finally {
                busy = false;
                showButtons();
                if (!draft && !edit.disabled) edit.focus({ preventScroll: true });
            }
        }

        panel.addEventListener('keydown', event => {
            if (event.key === 'Enter' && event.target.matches('input:not([type="checkbox"])')) event.preventDefault();
        });
        retry.querySelector('button').addEventListener('click', load);
        edit.addEventListener('click', () => {
            draft = clone(override || generated || { '@context': 'https://schema.org', '@graph': [] });
            showStatus('Editing the structured data for this post.');
            render();
            records.querySelector('.msc-schema-record[open] > .msc-schema-fields input, .msc-schema-record[open] > .msc-schema-fields textarea')?.focus({ preventScroll: true });
        });
        cancel.addEventListener('click', () => {
            draft = null;
            showStatus();
            render();
            edit.focus({ preventScroll: true });
        });
        switchView.addEventListener('click', () => {
            showDefaults = !showDefaults;
            showStatus();
            render();
        });
        save.addEventListener('click', () => persist('PUT'));
        reset.addEventListener('click', () => persist('DELETE'));
        if (panel.tagName === 'DETAILS') {
            panel.addEventListener('toggle', () => {
                if (panel.open) load();
            });
        } else {
            load();
        }
    }

    function registerBlockPanel(template) {
        const { createElement: el, useCallback, useState } = window.wp.element;
        const { Button, Modal } = window.wp.components;
        const { PluginDocumentSettingPanel } = window.wp.editor;

        function StructuredDataPanel() {
            const [open, setOpen] = useState(false);
            const attachEditor = useCallback(container => {
                if (!container) {
                    return;
                }
                container.replaceChildren(template.content.cloneNode(true));
                container.querySelectorAll('[data-msc-schema-path]').forEach(bind);
            }, []);

            return el(
                PluginDocumentSettingPanel,
                { name: 'schema', title: 'Structured Data' },
                el(Button, { variant: 'secondary', onClick: () => setOpen(true) }, 'View or edit structured data'),
                open && el(
                    Modal,
                    { title: 'Structured Data', size: 'large', onRequestClose: () => setOpen(false) },
                    el('div', { ref: attachEditor })
                )
            );
        }

        window.wp.plugins.registerPlugin('msc-structured-data', { render: StructuredDataPanel });
    }

    function start() {
        document.querySelectorAll('[data-msc-schema-path]').forEach(bind);
        const template = document.getElementById('msc-structured-data-template');
        if (template) {
            registerBlockPanel(template);
        }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
