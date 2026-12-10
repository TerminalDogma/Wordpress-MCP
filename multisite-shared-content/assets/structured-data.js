(() => {
    function bind(panel) {
        const path = panel.dataset.mscSchemaPath;
        const status = panel.querySelector('[data-schema-status]');
        const controls = panel.querySelector('[data-schema-controls]');
        const retry = panel.querySelector('[data-schema-retry]');
        const generated = panel.querySelector('#msc-schema-generated');
        const override = panel.querySelector('#msc-schema-override');
        const copy = panel.querySelector('[data-schema-copy]');
        const save = panel.querySelector('[data-schema-save]');
        const reset = panel.querySelector('[data-schema-reset]');
        const maxBytes = Number(panel.dataset.maxBytes);
        let stored = '';
        let active = false;
        let loaded = false;
        let busy = false;

        function updateControls() {
            copy.disabled = busy || !active || !generated.value;
            override.disabled = busy || !active;
            save.disabled = override.disabled || !override.value.trim() || override.value === stored;
            reset.disabled = busy || !stored;
        }

        function displayOverride(value) {
            stored = value;
            override.value = value;
        }

        async function load() {
            if (loaded || busy) {
                return;
            }
            busy = true;
            retry.hidden = true;
            status.textContent = 'Loading structured data…';
            try {
                const data = await window.wp.apiFetch({ path });
                generated.value = data.generated;
                displayOverride(data.override);
                active = data.active;
                status.textContent = [data.message, stored ? 'Custom override active.' : 'Automatic schema selected.'].filter(Boolean).join(' ');
                controls.hidden = !active && !stored;
                loaded = true;
            } catch (error) {
                status.textContent = error.message || 'Structured data could not be loaded.';
                retry.hidden = false;
            } finally {
                busy = false;
                updateControls();
            }
        }

        async function persist(method) {
            if (busy) {
                return;
            }
            if (method === 'PUT' && new Blob([override.value]).size > maxBytes) {
                status.textContent = 'Reduce the schema to 256 KB or less.';
                return;
            }
            busy = true;
            updateControls();
            status.textContent = method === 'PUT' ? 'Saving override…' : 'Restoring automatic schema…';
            try {
                const request = { path, method };
                if (method === 'PUT') {
                    request.data = { document: override.value };
                }
                const data = await window.wp.apiFetch(request);
                displayOverride(data.override);
                status.textContent = stored ? 'Custom schema saved for this site.' : 'Automatic schema restored.';
            } catch (error) {
                status.textContent = error.message || 'The schema change could not be saved.';
            } finally {
                busy = false;
                updateControls();
            }
        }

        if (panel.tagName === 'DETAILS') {
            panel.addEventListener('toggle', () => {
                if (panel.open) {
                    load();
                }
            });
        } else {
            load();
        }
        retry.querySelector('button').addEventListener('click', load);
        copy.addEventListener('click', () => {
            override.value = generated.value;
            override.focus();
            updateControls();
        });
        override.addEventListener('input', updateControls);
        save.addEventListener('click', () => persist('PUT'));
        reset.addEventListener('click', () => persist('DELETE'));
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
                el(Button, { variant: 'secondary', onClick: () => setOpen(true) }, 'Inspect or edit JSON-LD'),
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
