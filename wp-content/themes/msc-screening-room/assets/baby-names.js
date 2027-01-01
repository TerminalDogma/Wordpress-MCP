// The link also works as ordinary pagination without JavaScript.
(() => {
    const more = document.querySelector('.bn-more-lists');
    const lists = document.querySelector('.bn-citations');
    if (!more || !lists) return;
    more.addEventListener('click', async event => {
        if (event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        if (more.hasAttribute('aria-busy')) return;
        more.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(more.href);
            if (!response.ok || response.redirected) throw new Error('Unavailable list page');
            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            const items = doc.querySelectorAll('.bn-citations > article');
            const next = doc.querySelector('.bn-more-lists');
            if (!items.length || next?.href === more.href) throw new Error('Invalid list page');
            lists.append(...items);
            if (document.activeElement === more) items[0].querySelector('h3 a').focus();
            if (next) more.href = next.href;
            else more.remove();
        } catch {
            window.location.assign(more.href);
        } finally {
            more.removeAttribute('aria-busy');
        }
    });
})();

(() => {
    const panel = document.querySelector('.bn-saved');
    if (!panel) return;
    const key = 'msc-names:' + new URL(panel.dataset.directory).pathname;
    const extra = panel.querySelector('input[type=text]');
    const list = panel.querySelector('ul');
    const counts = document.querySelectorAll('.bn-count');
    const root = panel.closest('.bn');
    const listHeading = panel.querySelector('#bn-list-heading');
    const personal = panel.querySelector('.bn-personal');
    const autosave = personal.querySelector('.bn-autosave');
    const savedLabel = autosave.textContent;
    const cards = root.querySelectorAll('.bn-results .bn-spelling, .bn-profile .bn-hero');
    const skipResults = root.querySelector('.bn-skip-results');
    const compact = matchMedia('(max-width: 840px)');
    let favorites = new Map();

    const share = panel.querySelector('.bn-share');
    const email = share.querySelector('.bn-email');
    const shared = document.querySelector('.bn-shared');
    const alphabet = new Intl.Collator(panel.closest('[lang]').lang);
    let incoming = '';
    const validSlug = /^[a-z0-9_%~-]{1,200}$/i;
    let request;
    let received = [];
    const add = panel.querySelector('.bn-add');
    const nameField = add.querySelector('input');
    const addStatus = add.querySelector('[role=status]');
    const byName = (a, b) => alphabet.compare(a.name, b.name) || a.link.localeCompare(b.link);
    const myNames = () => Array.from(favorites, ([link, name]) => ({link, name}));

    function profileSlug(link) {
        return new URL(link).pathname.split('/').filter(Boolean).pop();
    }

    const permanent = panel.querySelector('.bn-permanent');
    const labels = permanent.dataset;
    const status = permanent.querySelector('[role=status]');
    const actionButton = action => permanent.querySelector('[data-action="' + action + '"]');
    const tabKey = key + ':editing';
    const accessKey = key + ':access';
    let accessGeneration = 0;
    let editor = null;
    let busy = false;
    let syncQueued = false;
    let opening = false;
    const hex = data => Array.from(new Uint8Array(data), byte => byte.toString(16).padStart(2, '0')).join('');
    const bytes = string => Uint8Array.from(string.match(/../g), pair => parseInt(pair, 16));
    const random = () => hex(crypto.getRandomValues(new Uint8Array(32)));
    const encoder = new TextEncoder();
    const digest = async value => hex(await crypto.subtle.digest('SHA-256', encoder.encode(value)));
    const slugsOf = () => Array.from(favorites.keys(), profileSlug);
    const editFragment = session => '#edit=' + session.secret + '.' + session.key;

    // Preserve the authenticated encryption format used by existing private lists.
    async function keysFor(secret) {
        const signing = await crypto.subtle.importKey('raw', bytes(await digest('match:' + secret)),
            {name: 'HMAC', hash: 'SHA-256'}, false, ['sign']);
        const cipher = await crypto.subtle.importKey('raw', bytes(await digest('name:' + secret)),
            'AES-GCM', false, ['encrypt', 'decrypt']);
        return {signing, cipher};
    }

    async function seal(secret, slugs) {
        const {signing, cipher} = await keysFor(secret);
        return Promise.all(slugs.map(async slug => {
            const plain = encoder.encode(slug);
            const token = await crypto.subtle.sign('HMAC', signing, plain);
            const iv = crypto.getRandomValues(new Uint8Array(12));
            const encrypted = await crypto.subtle.encrypt({name: 'AES-GCM', iv, additionalData: token}, cipher, plain);
            return hex(token) + ':' + hex(iv) + hex(encrypted);
        }));
    }

    async function unseal(secret, groups) {
        const {cipher} = await keysFor(secret);
        return Promise.all(groups.map(group => Promise.all(group.map(async item => {
            const [token, body] = item.split(':');
            const plain = await crypto.subtle.decrypt({
                name: 'AES-GCM', iv: bytes(body.slice(0, 24)), additionalData: bytes(token)
            }, cipher, bytes(body.slice(24)));
            const slug = new TextDecoder().decode(plain);
            if (!validSlug.test(slug)) throw new Error('Invalid name');
            return slug;
        }))));
    }

    async function lists(action, session, data = {}) {
        const id = await digest('pair:' + session.secret);
        const response = await fetch(labels.api, {
            keepalive: action === 'save',
            method: 'POST', credentials: 'omit', redirect: 'error', referrerPolicy: 'no-referrer',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({action, id, key: session.key, ...data})
        });
        if (!response.ok) throw new Error(String(response.status));
        return response.json();
    }

    function browserAccess() {
        try {
            const access = JSON.parse(localStorage.getItem(accessKey));
            if (/^[a-f0-9]{64}$/.test(access?.secret) && /^[a-f0-9]{64}$/.test(access?.key)) return access;
        } catch { /* A private link can still open in this tab. */ }
        return null;
    }

    function rememberAccess() {
        const previous = browserAccess();
        // Keep the grant separate from device favorites. Reload the ranking on a new visit.
        if (previous?.key === editor.key && previous.secret === editor.secret) {
            editor.device = previous.device;
            editor.browser = previous.browser;
            return;
        }
        editor.browser = random();
        const {key, secret, device, browser} = editor;
        try {
            localStorage.setItem(accessKey, JSON.stringify({key, secret, device, browser}));
        } catch { status.textContent = labels.storage; }
    }

    function rememberTab() {
        // A tab may carry unacknowledged edits through page navigation. Signing out
        // invalidates that draft too, without leaving a second copy of the private key.
        try {
            if (editor?.dirty) {
                const {version, browser} = editor;
                sessionStorage.setItem(tabKey, JSON.stringify({version, browser, entries: [...favorites]}));
            } else sessionStorage.removeItem(tabKey);
        } catch { /* Direct edit links still work without session storage. */ }
    }


    // Revoke remembered access when the owner deletes the list or rotates the key elsewhere.
    let accessTimer;
    function watchAccess() {
        clearTimeout(accessTimer);
        if (!editor) return;
        accessTimer = setTimeout(async () => {
            const session = editor;
            if (!session) return;
            try {
                await lists('state', session);
            } catch (error) {
                if (error.message === '410' && editor === session && !busy && !opening) leaveEditor(labels.inactive);
            }
            watchAccess();
        }, 30000);
    }

    function permanentControls() {
        permanent.hidden = !editor && !favorites.size && !opening && !status.textContent;
        panel.querySelector('.bn-start-note').hidden = !!favorites.size || opening;
        panel.querySelector('.bn-download').hidden = !editor;
        const saving = status.textContent === labels.saving;
        autosave.hidden = !editor || (editor.dirty && !saving) || !favorites.size || opening;
        autosave.classList.toggle('bn-saving', saving);
        autosave.textContent = saving ? labels.saving : savedLabel;
        status.classList.toggle('bn-confirmed', saving || status.textContent === labels.saved);
        panel.setAttribute('aria-busy', String(opening));
        permanent.querySelector('.bn-create-note').hidden = !!editor || !favorites.size || opening;
        panel.querySelector('.bn-initials').hidden = !favorites.size;
        permanent.querySelector('.bn-manage').hidden = !editor && !browserAccess();
        share.hidden = !favorites.size || opening;
        email.disabled = busy || !!editor?.dirty;
        add.hidden = opening || favorites.size >= 100;
        for (const row of permanent.querySelectorAll('.bn-setting:not(.bn-exit)')) row.hidden = !editor;
        actionButton('create').hidden = !!editor || opening || !!browserAccess();
        actionButton('rotate').hidden = actionButton('delete').hidden = actionButton('edit').hidden = !editor;
        actionButton('save').hidden = !editor?.dirty || busy;
        const issue = !window.crypto?.subtle ? labels.secure : favorites.size > 100 ? labels.limit : '';
        for (const button of permanent.querySelectorAll('button[data-action]')) {
            button.disabled = busy || opening || (!!issue && !['exit', 'delete'].includes(button.dataset.action));
        }
        actionButton('create').disabled ||= !favorites.size;
        actionButton('save').disabled ||= !editor?.dirty;
        if (issue) status.textContent = issue;
        else if (status.textContent === labels.limit) status.textContent = '';
    }

    const dialog = document.querySelector('.bn-email-dialog');
    const address = dialog.querySelector('input');
    const progress = dialog.querySelector('[role=status]');
    const messages = dialog.dataset;
    const cancel = dialog.querySelector('[type=button]');
    const send = dialog.querySelector('[type=submit]');
    const forms = JSON.parse(messages.forms);
    const receipt = document.querySelector('.bn-mail-receipt');
    const viewList = receipt.querySelector('button');
    const preview = dialog.querySelector('.bn-mail-preview');
    const formats = dialog.querySelector('.bn-formats');
    let outgoing = null;

    function markPicks() {
        const order = new Map([...favorites.keys()].map((link, index) => [link, index + 1]));
        for (const card of cards) {
            const chooser = card.querySelector('.bn-choose');
            if (chooser) chooser.hidden = false;
            const saved = [];
            for (const heart of card.querySelectorAll('.bn-heart')) {
                const rank = order.get(heart.dataset.link);
                if (!rank) continue;
                const label = panel.dataset.rank.replace('%d', rank);
                saved.push(chooser ? heart.dataset.name + ' · ' + label : label);
            }
            const tag = card.querySelector('.bn-pick');
            tag.hidden = !saved.length;
            tag.textContent = saved.join('   /   ');
        }
    }

    for (const chooser of root.querySelectorAll('.bn-choose')) {
        const options = document.getElementById(chooser.getAttribute('aria-controls'));
        const toggle = open => {
            chooser.setAttribute('aria-expanded', String(open));
            options.hidden = !open;
        };
        chooser.addEventListener('click', () => toggle(options.hidden));
        chooser.parentElement.addEventListener('keydown', event => {
            if (event.key === 'Escape' && !options.hidden) {
                toggle(false);
                chooser.focus();
            }
        });
        options.addEventListener('click', event => {
            if (!event.target.closest('.bn-heart')) return;
            toggle(false);
            chooser.focus({preventScroll: true});
        });
    }

    function showList() {
        listHeading.focus({preventScroll: true});
        personal.scrollIntoView({block: 'nearest', behavior: 'instant'});
    }

    // A sticky strip on phones takes only the height of the visible picks.
    const sizeStrip = () => root.style.setProperty('--bn-strip', (compact.matches && favorites.size ? personal.offsetHeight : 0) + 'px');
    if (window.ResizeObserver) new ResizeObserver(sizeStrip).observe(personal);
    // On a phone keep the entry field below the sticky strip, beside the list controls.
    function placeAddField() {
        if (compact.matches) personal.after(add);
        else list.before(add);
        sizeStrip();
    }
    placeAddField();
    compact.addEventListener('change', placeAddField);

    // Let keyboard users bypass long rankings without replacing a private URL fragment.
    skipResults?.addEventListener('click', () => {
        const results = root.querySelector('#bn-results');
        results.focus({preventScroll: true});
        results.scrollIntoView({block: 'start', behavior: 'instant'});
    });
    root.querySelector('select[name=bn_sort]')?.addEventListener('change', event => event.target.form.requestSubmit());
    viewList.addEventListener('click', () => {
        receipt.hidden = true;
        showList();
    });
    panel.querySelector('.bn-download').addEventListener('click', () => {
        if (!editor) return;
        const rows = [...favorites.values()].map((name, i) => ({name, rank: i + 1}));
        const url = URL.createObjectURL(new Blob([JSON.stringify(rows, null, 2)], {type: 'application/json'}));
        const a = document.createElement('a');
        a.href = url;
        a.download = 'baby-names.json';
        a.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });

    // The preview and URL are built together from one fixed copy. The A–Z link
    // carries only alphabetized public slugs, never the original ranks or edit key.
    function previewCopy() {
        const type = formats.querySelector(':checked').value;
        const rows = [...outgoing.copy];
        if (type === 'alpha') rows.sort(byName);
        outgoing.payload.fragment = '#' + type + '=' + rows.map(row => profileSlug(row.link)).join(',');
        dialog.querySelector('#bn-email-note').textContent = forms[type].note;
        preview.classList.toggle('bn-alphabetical', type === 'alpha');
        preview.querySelector('ol').replaceChildren(...rows.map(row => {
            const item = document.createElement('li');
            item.textContent = row.name;
            return item;
        }));
        preview.querySelector('ol').scrollTop = 0;
    }
    formats.addEventListener('change', previewCopy);
    email.addEventListener('click', () => {
        if (dialog.open || !favorites.size) return;
        presentMail({copy: myNames(), payload: {}, trigger: email}, forms.ranked);
    });

    function presentMail(pending, form) {
        outgoing = pending;
        receipt.hidden = true;
        dialog.querySelector('h2').textContent = form.title;
        dialog.querySelector('#bn-email-note').textContent = form.note;
        dialog.querySelector('label span').textContent = form.label;
        dialog.querySelector('#bn-email-remember').hidden = !pending.session;
        address.setAttribute('aria-describedby', pending.session ? 'bn-email-remember bn-email-status' : 'bn-email-status');
        address.autocomplete = pending.copy ? 'off' : 'email';
        progress.textContent = address.value = '';
        send.textContent = form.button;

        dialog.querySelector('.bn-mail-privacy details').open = false;
        preview.hidden = formats.hidden = !pending.copy;
        if (pending.copy) {
            formats.querySelector('[value=ranked]').checked = true;
            previewCopy();
        }
        dialog.showModal();
        if (dialog.scrollHeight === dialog.clientHeight) dialog.scrollTop = 0;
        else address.scrollIntoView({block: 'nearest', behavior: 'instant'});
    }

    // Keep the proposed selection in memory until WordPress accepts its edit-link email.
    function startList(entries, trigger) {
        if (dialog.open || opening || editor || !entries.size) return;
        if (browserAccess()) return openPermanent();
        if (!window.crypto?.subtle || entries.size > 100) {
            showList();
            status.textContent = entries.size > 100 ? labels.limit : labels.secure;
            permanentControls();
            return;
        }
        const session = {secret: random(), key: random()};
        const payload = {fragment: editFragment(session), start: 'create'};
        const single = !favorites.size && entries.size === 1;
        const title = single ? messages.single.replace('%s', () => entries.values().next().value) : messages.start;
        presentMail({session, payload, entries, trigger}, {
            title, note: favorites.size ? messages.newNote : messages.startNote,
            label: forms.edit.label, button: messages.submit
        });
    }

    function finishList(pending, result) {
        // Keep older, independent device favorites intact when importing them.
        const device = !favorites.size || !!browserAccess()?.device;
        favorites = pending.entries;
        nameField.value = addStatus.textContent = '';
        editor = {...pending.session, version: result.version, device};
        rememberAccess();
        rememberTab();
        if (device) rememberDevice();
        watchAccess();
        render();
    }

    function confirmEmail(pending, result) {
        if (outgoing !== pending) return;
        if (pending.session) finishList(pending, result);
        dialog.close();
        const trigger = pending.trigger;
        const card = trigger.closest('.bn-result');
        const hero = trigger.closest('.bn-hero');
        // Put the confirmation next to the name or control that sent the email.
        if (card) card.append(receipt);
        else if (hero) hero.after(receipt);
        else if (pending.session) permanent.before(receipt);
        else trigger.after(receipt);
        if (pending.session) receipt.append(viewList);
        else viewList.remove();
        receipt.hidden = false;
        receipt.querySelector('span').textContent = pending.session ?
            labels.saved + ' ' + messages.sent + (browserAccess() ? '' : ' ' + labels.storage) : messages.sent;
        receipt.scrollIntoView({block: 'nearest', behavior: 'instant'});
    }

    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', event => { if (send.disabled) event.preventDefault(); });
    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        address.value = '';
        preview.querySelector('ol').replaceChildren();
        outgoing = null;
    });
    dialog.querySelector('form').addEventListener('submit', async event => {
        event.preventDefault();
        if (!outgoing || send.disabled) return;
        send.disabled = cancel.disabled = formats.disabled = address.readOnly = true;
        progress.textContent = messages.sending;
        const pending = outgoing;
        const delivery = new AbortController();
        const timeout = setTimeout(() => delivery.abort(), 30000);
        try {
            if (pending.session) {
                const slugs = Array.from(pending.entries.keys(), profileSlug);
                pending.payload.items = await seal(pending.session.secret, slugs);
            }
            const response = await fetch(messages.api, {
                signal: delivery.signal,
                method: 'POST', credentials: 'omit', redirect: 'error', referrerPolicy: 'no-referrer',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({...pending.payload, email: address.value.trim()})
            });
            const result = response.ok ? await response.json() : null;
            if (!result?.sent) {
                progress.textContent = ({400: messages.invalid, 410: messages.inactive,
                    429: messages.limited})[response.status] || messages.error;
                return;
            }
            confirmEmail(pending, result);
        } catch {
            progress.textContent = messages.error;
            // A lost response can follow a successful send. Never send another email automatically.
            if (pending.session && pending.payload.items) {
                try {
                    const state = await lists('read', pending.session);
                    if (JSON.stringify(state.items) === JSON.stringify(pending.payload.items)) {
                        confirmEmail(pending, state);
                    }
                } catch { /* Keep the form open for retry. */ }
            }
        } finally {
            clearTimeout(timeout);
            send.disabled = cancel.disabled = formats.disabled = address.readOnly = false;
        }
    });

    function leaveEditor(message, forget = true) {
        receipt.hidden = true;
        permanent.querySelector('.bn-manage').open = false;
        ++accessGeneration;
        clearTimeout(accessTimer);
        syncQueued = false;
        if (forget) {
            const access = browserAccess();
            if (!editor || access?.key === editor.key) {
                try {
                    if (access?.device) localStorage.removeItem(key);
                    localStorage.removeItem(accessKey);
                } catch { /* No persistent access in this browser. */ }
            }
        }
        if (dialog.open) dialog.close();
        opening = false;
        list.inert = false;
        editor = null;
        nameField.value = addStatus.textContent = '';
        rememberTab();
        if (/^#edit=/.test(location.hash)) history.replaceState(null, '', location.pathname + location.search);
        favorites = new Map();
        load();
        status.textContent = message;
        render();
    }

    async function replaceEditLink() {
        const session = editor;
        const replacement = random();
        const next = {...session, key: replacement};
        try {
            await lists('rotate', session, {replacement});
        } catch (error) {
            if (['400', '404', '409', '410'].includes(error.message)) throw error;
            // If the response was lost, check the new key without repeating the write.
            // Keep checking without repeating the write during a longer outage.
            while (editor === session) {
                try {
                    await lists('state', next);
                    break;
                } catch (check) {
                    if (check.message === '404' || check.message === '410') throw error;
                    if (editor !== session) return;
                    status.textContent = labels.uncertain;
                    await new Promise(resolve => setTimeout(resolve, 5000));
                }
            }
        }
        if (editor !== session) return;
        editor = {...session, key: replacement};
        rememberAccess();
        rememberTab();
        watchAccess();
        if (location.hash.startsWith('#edit=')) history.replaceState(null, '', editFragment(editor));
        status.textContent = labels.rotated + (editor.dirty ? ' ' + labels.dirty : '');
    }

    async function permanentAction(action) {
        if (busy || opening) return;
        if (action === 'create') return startList(new Map(favorites), actionButton(action));
        if (action === 'rotate' && (!editor || !window.confirm(labels.rotateConfirm))) return;
        if (action === 'delete' && (!editor || !window.confirm(labels.deleteConfirm))) return;
        if (action === 'exit' && editor?.dirty && !window.confirm(labels.discard)) return;
        receipt.hidden = true;
        busy = true;
        status.textContent = action === 'save' ? labels.saving : '';
        permanentControls();
        try {
            if (action === 'rotate') {
                await replaceEditLink();
                return;
            }
            if (action === 'delete') {
                const session = editor;
                await lists('delete', session, {confirm: true, version: session.version});
                if (editor === session) leaveEditor(labels.deleted);
                return;
            }
            if (action === 'exit') return leaveEditor(labels.signedOut);
            if (action === 'edit') {
                presentMail({payload: {fragment: editFragment(editor)}, trigger: actionButton('edit')}, forms.edit);
                return;
            }
            if (action !== 'save' || !editor?.dirty) return;
            const session = editor;
            syncQueued = false;
            const slugs = slugsOf();
            const items = await seal(session.secret, slugs);
            let result;
            try {
                result = await lists('save', session, {items, version: session.version});
            } catch (error) {
                // Navigation or a lost response can leave this tab one version behind.
                // Accept only the exact ordered selection, never overwrite a conflicting edit.
                if (error.message !== '409' && !(error instanceof TypeError)) throw error;
                const latest = await lists('read', session);
                if (latest.version <= session.version || latest.items.length !== items.length ||
                    items.some((item, index) => item.slice(0, 64) !== latest.items[index].slice(0, 64))) throw error;
                result = latest;
            }
            if (editor !== session) return;
            editor = {...session, version: result.version, dirty: JSON.stringify(slugs) !== JSON.stringify(slugsOf())};
            rememberTab();
            status.textContent = editor.dirty ? labels.saving : labels.saved;
        } catch (error) {
            if (action === 'save') syncQueued = false;
            if (error.message === '410' && editor) return leaveEditor(labels.inactive);
            status.textContent = ({409: labels.conflict, 410: labels.inactive})[error.message] || labels.error;
        } finally {
            busy = false;
            permanentControls();
            if (action === 'save' && editor?.dirty && !syncQueued) {
                actionButton('save').scrollIntoView({block: 'center', behavior: 'instant'});
            }
            // Serialize rapid edits against the last acknowledged version.
            if (syncQueued && editor?.dirty) permanentAction('save');
        }
    }
    permanent.addEventListener('click', event => {
        const button = event.target.closest('button[data-action]');
        if (button) permanentAction(button.dataset.action);
    });

    async function openPermanent() {
        receipt.hidden = true;
        const hash = location.hash;
        const explicit = /^#edit=([a-f0-9]{64})\.([a-f0-9]{64})$/.exec(hash);
        const session = explicit ? {secret: explicit[1], key: explicit[2]} :
            (!editor ? browserAccess() : null);
        const generation = ++accessGeneration;
        if (opening) {
            opening = false;
            list.inert = false;
            render();
        }
        if (!session) {
            if (/^#edit=/.test(hash)) {
                showList();
                status.textContent = labels.error;
                permanentControls();
            }
            return;
        }
        opening = true;
        for (const heart of document.querySelectorAll('.bn-heart')) heart.disabled = true;
        list.replaceChildren();
        list.inert = true;
        status.textContent = '';
        permanentControls();
        if (explicit) showList();
        try {
            const data = await lists('read', session);
            const [slugs] = await unseal(session.secret, [data.items]);
            const rows = slugs.length ? await lookup({slugs}) : [];
            if (generation !== accessGeneration || hash !== location.hash) return;
            editor = {...session, version: data.version};
            rememberAccess();
            watchAccess();
            favorites = new Map(rows.map(row => [row.link, row.name]));
            if (rows.length !== slugs.length) status.textContent = labels.error;
            rememberTab();
        } catch (error) {
            if (hash !== location.hash || generation !== accessGeneration) return;
            if (['404', '410'].includes(error.message)) {
                leaveEditor(labels.inactive, browserAccess()?.key === session.key);
            } else {
                status.textContent = labels.error;
                showList();
            }
        } finally {
            if (generation === accessGeneration) {
                opening = false;
                list.inert = false;
                render();
            }
        }
    }

    async function lookup(query, signal) {
        const response = await fetch(labels.api.replace('/lists', '/resolve'), {
            method: 'POST', credentials: 'omit', signal,
            headers: {'Content-Type': 'application/json'}, body: JSON.stringify(query)
        });
        if (!response.ok) throw new Error('Lookup failed');
        return response.json();
    }

    add.addEventListener('submit', async event => {
        event.preventDefault();
        const button = add.querySelector('button');
        if (opening || button.disabled) return;
        const browser = editor?.browser;
        button.disabled = nameField.readOnly = true;
        addStatus.textContent = '';
        try {
            const [row] = await lookup({name: nameField.value.trim().normalize('NFC')});
            if (browser !== editor?.browser || opening || dialog.open) return;
            if (!row) addStatus.textContent = add.dataset.unknown;
            else if (favorites.has(row.link)) addStatus.textContent = add.dataset.duplicate;
            else if (!editor) startList(new Map(favorites).set(row.link, row.name), button);
            else if (favorites.size < 100) {
                favorites.set(row.link, row.name);
                nameField.value = '';
                save();
                if (compact.matches) list.scrollLeft = list.scrollWidth;
                else list.scrollTop = list.scrollHeight;
            }
        } catch {
            addStatus.textContent = labels.error;
        } finally {
            button.disabled = nameField.readOnly = false;
        }
    });
    nameField.addEventListener('input', () => { addStatus.textContent = ''; });

    async function openSharedList() {
        request?.abort();
        shared.hidden = true;
        received = [];
        shared.querySelector('tbody').replaceChildren();
        const fragment = /^#(names|ranked|alpha|combined)=(.*)$/.exec(location.hash);
        const retired = /^#(live|join)=/.test(location.hash);
        if (!fragment && !retired) return;
        incoming = fragment?.[1] || '';
        const message = shared.querySelector('[role=status]');
        message.textContent = retired ? shared.dataset.retired : '';
        if (fragment) {
            const controller = new AbortController();
            request = controller;
            try {
                const slugs = fragment[2].split(',');
                if (slugs.length > 500 || new Set(slugs).size !== slugs.length ||
                    !slugs.every(slug => validSlug.test(slug))) throw new Error('Invalid list');
                const rows = new Map();
                for (let i = 0; i < slugs.length; i += 100) {
                    const batch = await lookup({slugs: slugs.slice(i, i + 100)}, controller.signal);
                    if (controller.signal.aborted) return;
                    for (const row of batch) rows.set(profileSlug(row.link), row);
                }
                if (!rows.size) throw new Error('Empty list');
                // Leave a gap when a profile is no longer public. Moving the next name
                // up would create a false exact-rank match on a ranked copy.
                received = slugs.map(slug => rows.get(slug));
                if (rows.size < slugs.length) message.textContent = shared.dataset.missing;
                if (incoming === 'alpha') received = received.filter(Boolean).sort(byName);
            } catch {
                if (controller.signal.aborted) return;
                message.textContent = shared.dataset.error;
            }
        }
        shared.hidden = false;
        compareFavorites();
        shared.focus({preventScroll: true});
        shared.scrollIntoView({block: 'start', behavior: 'instant'});
    }

    function load() {
        if (!editor && !opening) loadDeviceFavorites();
    }

    function loadDeviceFavorites() {
        try {
            const entries = JSON.parse(localStorage.getItem(key) || '[]');
            favorites = new Map(entries.filter(([link, name]) =>
                typeof name === 'string' && typeof link === 'string' &&
                link.startsWith(panel.dataset.directory.replace(/\/$/, '') + '/')
            ));
        } catch { /* Keep the list usable in memory when storage is blocked. */ }
    }

    // Match the finder's accent groups. Keep the original names and links for sharing and editing.
    const accentKey = row => row?.name.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replaceAll('ø', 'o');

    function compareFavorites() {
        const summary = shared.querySelector('.bn-comparison');
        const table = shared.querySelector('table');
        const body = table.querySelector('tbody');
        const mine = myNames();
        const ranked = incoming !== 'alpha';
        const legacy = incoming === 'combined';
        const compare = !legacy && received.length && mine.length;
        if (!ranked) mine.sort(byName);
        // A list may contain both spellings. Count the name once, but mark each matching position.
        const mineKeys = mine.map(accentKey);
        const theirKeys = received.map(accentKey);
        const theirs = new Set(theirKeys);
        const common = new Set(mineKeys.filter(key => theirs.has(key)));
        const matches = common.size;
        const sameRank = i => ranked && mineKeys[i] !== undefined && mineKeys[i] === theirKeys[i];
        const exact = mineKeys.some((_, i) => sameRank(i));
        const other = [mineKeys, theirKeys].some(keys => keys.some((key, i) => common.has(key) && !sameRank(i)));
        shared.querySelector('h2').textContent = legacy ? shared.dataset.combined :
            compare ? shared.dataset.compare : shared.dataset.title;
        const text = summary.dataset;
        summary.textContent = !received.length || legacy ? '' : !compare ? text.empty :
            !matches ? text.none : matches === 1 ? text.one : text.many.replace('%d', matches);
        const legend = shared.querySelector('.bn-key');
        legend.hidden = !compare || !matches;
        legend.querySelector('.bn-same').hidden = !exact;
        legend.querySelector('.bn-both').hidden = !other;
        table.hidden = !received.length;
        table.tHead.hidden = !compare;
        body.replaceChildren();
        const count = compare ? Math.max(mine.length, received.length) : received.length;
        for (let i = 0; i < count; ++i) {
            const row = body.insertRow();
            const same = compare && sameRank(i);
            if (same) row.className = 'bn-joined';
            const columns = compare ? [mine[i], received[i]] : [received[i]];
            columns.forEach((item, column) => {
                const cell = row.insertCell();
                if (!item) return;
                const match = compare && common.has(column ? theirKeys[i] : mineKeys[i]);
                const box = document.createElement('div');
                box.className = 'bn-cell ' + (same ? 'bn-same' : match ? 'bn-both' : 'bn-solo');
                cell.append(box);
                if (ranked) {
                    const number = document.createElement('span');
                    number.className = 'bn-number';
                    number.textContent = i + 1;
                    box.append(number);
                }
                const name = document.createElement('a');
                name.href = item.link;
                name.textContent = item.name;
                box.append(name);
                if (match) {
                    const symbol = legend.querySelector(same ? '.bn-same' : '.bn-both');
                    const label = document.createElement('span');
                    label.className = 'screen-reader-text';
                    label.textContent = symbol.textContent;
                    box.append(label);
                    const icon = symbol.querySelector('svg').cloneNode(true);
                    if (!same) box.append(icon);
                    else if (column === 0) {
                        const star = document.createElement('span');
                        star.className = 'bn-star';
                        star.append(icon);
                        cell.append(star);
                    }
                } else if (!compare && !legacy) {
                    const heart = shared.querySelector('template').content.firstElementChild.cloneNode(true);
                    heart.dataset.name = item.name;
                    heart.dataset.link = item.link;
                    heart.setAttribute('aria-label', heart.getAttribute('aria-label') + item.name);
                    heart.hidden = false;
                    box.append(heart);
                }
            });
        }
    }

    const rankHelp = panel.querySelector('.bn-rank-help');
    let selected = null;
    let drag = null;
    let ignoreClick = false;

    function moveName(from, to) {
        if (from === to || to < 0 || to >= favorites.size) return;
        const entries = [...favorites];
        const [entry] = entries.splice(from, 1);
        entries.splice(to, 0, entry);
        favorites = new Map(entries);
        save();
        focusRow(to, '.bn-rank');
    }

    function focusRow(index, control) {
        const row = list.children[index];
        if (!row) return listHeading.focus({preventScroll: true});
        row.querySelector(control).focus({preventScroll: true});
        // Scroll only the list. Focusing the sticky row must not move the search results.
        const box = list.getBoundingClientRect();
        const item = row.getBoundingClientRect();
        const offset = (start, end) => Math.min(0, item[start] - box[start]) || Math.max(0, item[end] - box[end]);
        list.scrollBy({left: offset('left', 'right'), top: offset('top', 'bottom'), behavior: 'instant'});
    }

    function selectRank(handle) {
        selected?.setAttribute('aria-pressed', 'false');
        selected = handle;
        selected?.setAttribute('aria-pressed', 'true');
    }

    function position(handle) {
        return Array.prototype.indexOf.call(list.children, handle.parentElement);
    }

    // Tapping two ranks is an alternative to dragging.
    list.addEventListener('click', event => {
        const handle = event.target.closest('.bn-rank');
        if (!handle || (ignoreClick && event.detail)) return;
        if (!selected || selected === handle) return selectRank(selected ? null : handle);
        const from = position(selected);
        const to = position(handle);
        const entries = [...favorites];
        [entries[from], entries[to]] = [entries[to], entries[from]];
        favorites = new Map(entries);
        save();
        focusRow(to, '.bn-rank');
    });

    list.addEventListener('keydown', event => {
        const handle = event.target.closest('.bn-rank');
        if (!handle) return;
        const i = position(handle);
        const targets = {ArrowUp: i - 1, ArrowLeft: i - 1, ArrowDown: i + 1, ArrowRight: i + 1,
            Home: 0, End: favorites.size - 1};
        if (Object.hasOwn(targets, event.key)) {
            event.preventDefault();
            moveName(i, targets[event.key]);
        }
    });

    function stopDrag() {
        if (!drag) return;
        cancelAnimationFrame(drag.frame);
        drag.target?.classList.remove('bn-drop');
        drag.row.classList.remove('bn-dragging');
        drag.row.style.removeProperty('transform');
        drag = null;
    }

    function trackDrag() {
        const d = drag;
        const rect = list.getBoundingClientRect();
        const horizontal = compact.matches;
        const pointer = horizontal ? d.x : d.y;
        const start = horizontal ? rect.left : rect.top;
        const end = horizontal ? rect.right : rect.bottom;
        const edge = pointer < start + 24 ? -9 : pointer > end - 24 ? 9 : 0;
        if (edge) list.scrollBy({left: horizontal ? edge : 0, top: horizontal ? 0 : edge, behavior: 'instant'});
        const dx = d.x - d.startX + list.scrollLeft - d.left;
        const dy = d.y - d.startY + list.scrollTop - d.top;
        d.row.style.transform = 'translate(' + dx + 'px,' + dy + 'px)';
        const hit = document.elementFromPoint(
            Math.min(rect.right - 8, Math.max(rect.left + 8, d.x)),
            Math.min(rect.bottom - 8, Math.max(rect.top + 8, d.y))
        )?.closest('li');
        d.target?.classList.remove('bn-drop');
        d.target = hit?.parentElement === list ? hit : null;
        d.target?.classList.add('bn-drop');
        if (edge) d.frame = requestAnimationFrame(trackDrag);
    }

    list.addEventListener('pointerdown', event => {
        const handle = event.target.closest('.bn-rank');
        if (!handle || !event.isPrimary || event.button !== 0 || drag) return;
        ignoreClick = false;
        handle.setPointerCapture(event.pointerId);
        drag = {id: event.pointerId, row: handle.parentElement, startX: event.clientX,
            startY: event.clientY, left: list.scrollLeft, top: list.scrollTop, from: position(handle)};
    });

    list.addEventListener('pointermove', event => {
        if (drag?.id !== event.pointerId) return;
        drag.x = event.clientX;
        drag.y = event.clientY;
        if (!drag.moving) {
            if (Math.hypot(drag.x - drag.startX, drag.y - drag.startY) < 5) return;
            selectRank(null);
            ignoreClick = true;
            drag.moving = true;
            drag.row.classList.add('bn-dragging');
        }
        cancelAnimationFrame(drag.frame);
        trackDrag();
    });

    list.addEventListener('pointerup', event => {
        if (drag?.id !== event.pointerId) return;
        const {from, target} = drag;
        stopDrag();
        if (target) moveName(from, Array.prototype.indexOf.call(list.children, target));
    });
    list.addEventListener('lostpointercapture', stopDrag);
    list.addEventListener('pointercancel', stopDrag);
    window.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            stopDrag();
            selectRank(null);
        }
    });

    function render() {
        if (opening) return;
        stopDrag();
        selectRank(null);
        rankHelp.hidden = favorites.size < 2;
        for (const count of counts) count.textContent = favorites.size;
        panel.classList.toggle('bn-has-names', favorites.size > 0);
        for (const button of document.querySelectorAll('.bn-heart')) {
            button.hidden = false;
            button.disabled = false;
            button.setAttribute('aria-pressed', favorites.has(button.dataset.link));
        }
        if (shared && !shared.hidden) compareFavorites();
        permanentControls();
        list.replaceChildren();
        for (const [link, name] of favorites) {
            const row = document.createElement('li');
            const rank = document.createElement('button');
            rank.type = 'button';
            rank.className = 'bn-rank';
            rank.textContent = list.children.length + 1;
            rank.disabled = favorites.size < 2;
            rank.setAttribute('aria-label', rankHelp.dataset.rank + ' ' + rank.textContent + ', ' + name);
            rank.setAttribute('aria-describedby', rankHelp.id);
            rank.setAttribute('aria-pressed', 'false');
            const full = (name + ' ' + extra.value).trim();
            const initials = document.createElement('b');
            initials.textContent = full.split(/\s+/).map(word => Array.from(word)[0]).join('').toLocaleUpperCase();
            const profile = document.createElement('a');
            profile.href = link;
            profile.textContent = full;
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'bn-remove';
            remove.textContent = '×';
            remove.setAttribute('aria-label', panel.dataset.remove + ' ' + name);
            remove.addEventListener('click', () => {
                const index = position(remove);
                favorites.delete(link);
                save();
                focusRow(Math.min(index, favorites.size - 1), '.bn-remove');
            });
            row.append(rank, initials, profile, remove);
            list.append(row);
        }
        markPicks();
        sizeStrip();
    }

    function rememberDevice() {
        try { localStorage.setItem(key, JSON.stringify([...favorites])); } catch { /* Private browsing. */ }
    }

    function save() {
        receipt.hidden = true;
        if (!editor || editor.device) rememberDevice();
        if (editor) {
            editor.dirty = true;
            status.textContent = labels.saving;
            rememberTab();
            syncQueued = true;
            if (!busy) permanentAction('save');
        }
        render();
    }

    panel.closest('.bn').addEventListener('click', event => {
        const button = event.target.closest('.bn-heart');
        if (!button || opening) return;
        const {link, name} = button.dataset;
        if (favorites.has(link)) favorites.delete(link);
        else if (!editor) return startList(new Map(favorites).set(link, name), button);
        else if (favorites.size >= 100) {
            showList();
            status.textContent = labels.limit;
            return;
        } else favorites.set(link, name);
        const adding = favorites.has(link);
        save();
        if (adding) {
            if (compact.matches) list.scrollLeft = list.scrollWidth;
            else list.scrollTop = list.scrollHeight;
        }
    });
    if (!/^#edit=/.test(location.hash)) {
        try {
            const tab = JSON.parse(sessionStorage.getItem(tabKey));
            const access = browserAccess();
            if (access && tab?.browser === access.browser && tab?.entries) {
                editor = {...access, version: tab.version, dirty: true};
                favorites = new Map(tab.entries);
                status.textContent = labels.dirty;
            }
        } catch { /* No active tab session. */ }
    }
    async function openLists() {
        const hash = location.hash;
        if (shared) {
            request?.abort();
            shared.hidden = true;
        }
        await openPermanent();
        if (shared && hash === location.hash) openSharedList();
    }
    window.addEventListener('hashchange', openLists);
    if (shared) {
        shared.querySelector('.bn-quit-copy').addEventListener('click', () => {
            history.replaceState(null, '', location.pathname + location.search);
            openSharedList();
            showList();
        });
    }
    extra.addEventListener('input', render);
    function checkBrowserAccess() {
        if (editor && editor.browser !== browserAccess()?.browser) leaveEditor(labels.signedOut, false);
    }
    window.addEventListener('pageshow', event => {
        if (event.persisted) checkBrowserAccess();
        load();
        render();
    });
    window.addEventListener('storage', event => {
        if (event.key === accessKey || event.key === null) {
            if (opening && !browserAccess()) leaveEditor(labels.signedOut, false);
            else checkBrowserAccess();
            if (!editor && !opening && browserAccess()) openPermanent();
        }
        if (event.key === key) { load(); render(); }
    });
    panel.hidden = false;
    load();
    render();
    if (skipResults) skipResults.hidden = false;
    openLists();
    watchAccess();
    if (editor?.dirty && !opening && !panel.hidden) permanentAction('save');
})();
