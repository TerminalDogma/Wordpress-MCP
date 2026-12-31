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
    const cards = root.querySelectorAll('.bn-results .bn-result, .bn-profile .bn-hero');
    const skipResults = root.querySelector('.bn-skip-results');
    const paired = root.querySelector('.bn-paired');
    const compact = matchMedia('(max-width: 840px)');
    let copyMatchesOnly = false;
    let favorites = new Map();

    const share = panel.querySelector('.bn-share');
    const email = share.querySelector('.bn-email');
    const shared = document.querySelector('.bn-shared');
    const mode = share.querySelector('.bn-share-mode');
    const combinedOption = new Option(mode.dataset.matches, 'combined');
    const chooseFormat = new Option(mode.dataset.choose, '');
    chooseFormat.disabled = true;
    const shareHelp = share.querySelector('.bn-share-help');
    const alphabet = new Intl.Collator(panel.closest('[lang]').lang);
    let incoming = '';
    let combined = '';
    const shareUrls = new WeakMap();
    const matchShare = shared?.querySelector('.bn-share-matches');
    const validSlug = /^[a-z0-9_%~-]{1,200}$/i;
    let request;
    let snapshotCards = [];

    function profileSlug(link) {
        return new URL(link).pathname.split('/').filter(Boolean).pop();
    }

    function snapshot(type, slugs) {
        return slugs.length ? panel.dataset.directory + '#' + type + '=' + slugs.join(',') : '';
    }

    function updateShare(container, url) {
        if (shareUrls.get(container) === url) return;
        shareUrls.set(container, url);
        if (container.contains(receipt)) receipt.hidden = true;
    }

    const permanent = panel.querySelector('.bn-permanent');
    const labels = permanent.dataset;
    const status = permanent.querySelector('[role=status]');
    const actionButton = action => permanent.querySelector('[data-action="' + action + '"]');
    const connect = permanent.querySelector('.bn-connect');
    const createInvitation = actionButton('invite').textContent;
    const sendInvitation = actionButton('email_invite').textContent;
    const tabKey = key + ':editing';
    const accessKey = key + ':access';
    let accessGeneration = 0;
    const directory = panel.dataset.directory;
    let editor = null;
    let joining = null;
    let invite = '';
    let busy = false;
    let syncQueued = false;
    let opening = false;
    const hex = data => Array.from(new Uint8Array(data), byte => byte.toString(16).padStart(2, '0')).join('');
    const bytes = string => Uint8Array.from(string.match(/../g), pair => parseInt(pair, 16));
    const random = () => hex(crypto.getRandomValues(new Uint8Array(32)));
    const encoder = new TextEncoder();
    const digest = async value => hex(await crypto.subtle.digest('SHA-256', encoder.encode(value)));
    const slugsOf = () => Array.from(favorites.keys(), profileSlug);
    const listLink = (type, session) => directory + '#' + type + '=' + session.secret +
        (type === 'live' ? (session.connection ? '.' + session.connection : '') : '.' + session.key);

    // Independent keys for each pair. The lists endpoint compares tokens without receiving the secret.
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
            if (joining) sessionStorage.setItem(tabKey, JSON.stringify({joining}));
            else if (editor?.dirty) {
                const {version, browser} = editor;
                sessionStorage.setItem(tabKey, JSON.stringify({version, browser, entries: [...favorites]}));
            } else sessionStorage.removeItem(tabKey);
        } catch { /* Direct edit links still work without session storage. */ }
    }

    let pairingTimer;
    function updateConnection(state) {
        const ended = editor.paired && !state.paired;
        if (!state.waiting || editor.pending !== state.pending) invite = '';
        if (permanent.contains(receipt) && (ended || editor.pending !== state.pending ||
            editor.connection !== state.connection)) receipt.hidden = true;
        editor = {...editor, paired: state.paired, connection: state.connection, waiting: state.waiting, pending: state.pending, expires: state.expires};
        if (ended) status.textContent = labels.disconnected + (editor.dirty ? ' ' + labels.dirty : '');
        rememberTab();
        permanentControls();
        refreshPair();
    }

    function watchConnection() {
        clearTimeout(pairingTimer);
        if (!editor) return;
        pairingTimer = setTimeout(async () => {
            const session = editor;
            if (!session) return;
            try {
                const state = await lists('state', session);
                if (editor === session && !busy && !opening &&
                    (session.paired !== state.paired || session.waiting !== state.waiting ||
                        session.pending !== state.pending || session.connection !== state.connection)) updateConnection(state);
            } catch (error) {
                if (error.message === '410' && editor === session && !busy && !opening) leaveEditor(labels.inactive);
            }
            watchConnection();
        }, editor.waiting ? 5000 : 30000);
    }

    function invitationDeadline() {
        const when = new Intl.DateTimeFormat(panel.closest('[lang]').lang, {
            dateStyle: 'medium', timeStyle: 'short'
        }).format(editor.expires * 1000);
        return connect.dataset.expires.replace('%s', when);
    }

    function permanentControls() {
        permanent.hidden = !editor && !joining && !favorites.size && !opening && !status.textContent;
        panel.querySelector('.bn-join-note').hidden = !joining;
        panel.querySelector('.bn-start-note').hidden = !!favorites.size || !!joining || opening;
        panel.querySelector('.bn-download').hidden = !editor;
        const saving = status.textContent === labels.saving;
        autosave.hidden = !editor || (editor.dirty && !saving) || !favorites.size || opening;
        autosave.classList.toggle('bn-saving', saving);
        autosave.textContent = saving ? labels.saving : savedLabel;
        status.classList.toggle('bn-confirmed', saving || status.textContent === labels.saved);
        panel.setAttribute('aria-busy', String(opening));
        permanent.querySelector('.bn-create-note').hidden = !!editor || !!joining || !favorites.size || opening;
        panel.querySelector('.bn-initials').hidden = !favorites.size;
        permanent.querySelector('.bn-manage').hidden = !editor && !joining && !browserAccess();
        for (const row of permanent.querySelectorAll('.bn-setting:not(.bn-exit)')) {
            row.hidden = !editor || (row.classList.contains('bn-partner-setting') && !editor.paired);
        }
        connect.hidden = !editor || editor.paired;
        const waiting = !!editor?.waiting;
        const pending = connect.querySelector('.bn-pending');
        pending.hidden = !waiting;
        const sent = waiting && invite && editor.sentInvite === editor.pending;
        const sendButton = actionButton('email_invite');
        sendButton.textContent = sent ? sendButton.dataset.resend : sendInvitation;
        if (waiting) {
            const message = sent ? pending.dataset.sent : invite ? pending.dataset.ready : pending.dataset.pending;
            const note = message + (editor.expires ? ' ' + invitationDeadline() : '');
            if (pending.textContent !== note) pending.textContent = note;
        }
        connect.querySelector('.bn-invite-help').hidden = waiting;
        connect.querySelector('.bn-invite-change').hidden = !waiting;
        actionButton('invite').textContent = waiting ? connect.dataset.replace : createInvitation;
        actionButton('invite').classList.toggle('bn-secondary', waiting);
        paired.hidden = !editor?.paired || panel.hidden || opening;
        permanent.querySelector('.bn-live-tools').hidden = !editor?.paired;
        if (editor?.paired) permanent.querySelector('.bn-live-tools .bn-link').href = listLink('live', editor);
        else permanent.querySelector('.bn-live-tools .bn-link').removeAttribute('href');
        actionButton('create').hidden = !!editor || !!joining || opening || !!browserAccess();
        actionButton('join').hidden = !joining || !favorites.size;
        actionButton('rotate').hidden = actionButton('delete').hidden = actionButton('edit').hidden = !editor;
        actionButton('save').hidden = !editor?.dirty || busy;
        const exitHelp = permanent.querySelector('#bn-exit-help');
        exitHelp.textContent = joining ? exitHelp.dataset.leave : exitHelp.dataset.signOut;
        actionButton('exit').textContent = joining ? labels.leaveInvite : labels.signOut;
        actionButton('email_invite').hidden = !invite;
        actionButton('cancel_invite').hidden = !editor?.pending || !editor.waiting || editor.paired;
        const issue = !window.crypto?.subtle ? labels.secure : favorites.size > 100 ? labels.limit : '';
        for (const button of permanent.querySelectorAll('button[data-action]')) {
            button.disabled = busy || opening || (!!issue && !['exit', 'delete'].includes(button.dataset.action));
        }
        actionButton('join').disabled ||= !favorites.size;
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
    let outgoing = null;

    // Public live links never call this private, editor-authenticated comparison.
    const pair = paired.querySelector('.bn-pair-main');
    const grant = paired.querySelector('.bn-choice input');
    const pairStatus = pair.querySelector('.bn-pair-status');
    const pairEmpty = pair.querySelector('.bn-pair-empty');
    const pairTable = pair.querySelector('table');
    const pairList = pair.querySelector('ol');
    let pairTimer, pairRequest, sharing, displayedPair;
    let matchesOnly = false;
    let partnerPicks = new Set();
    let matchedNames = [];

    // Use the same ranks on the directory, a name profile and the editable list.
    function markPicks() {
        const order = new Map([...favorites.keys()].map((link, index) => [link, index + 1]));
        for (const card of cards) {
            const heart = card.querySelector('.bn-heart');
            const rank = order.get(heart.dataset.link);
            const partner = partnerPicks.has(profileSlug(heart.dataset.link));
            const tag = card.querySelector('.bn-pick');
            tag.hidden = !rank && !partner;
            tag.textContent = [rank ? pair.dataset.rank.replace('%d', rank) : '',
                partner ? (rank ? pair.dataset.match : pair.dataset.partner) : ''].filter(Boolean).join('\n');
            card.classList.toggle('bn-mutual', !!rank && partner);
        }
        for (const row of list.children) {
            const match = partnerPicks.has(profileSlug(row.querySelector('a').href));
            row.querySelector('.bn-mutual-label').hidden = !match;
        }
    }

    function clearPair() {
        displayedPair = null;
        partnerPicks.clear();
        matchedNames = [];
        updateChoices();
        markPicks();
        pairTable.hidden = pairList.hidden = pairEmpty.hidden = true;
        pairTable.querySelector('tbody').replaceChildren();
        pairList.replaceChildren();
        pair.querySelector('.bn-view-switch').hidden = true;
    }

    function closePair() {
        clearTimeout(pairTimer);
        pairRequest?.abort();
        clearPair();
        sharing = null;
        grant.disabled = true;
        grant.checked = matchesOnly = false;
        pairStatus.textContent = '';
    }

    function setSwitch(container, visible, matches, all, only) {
        const toggle = container.querySelector('.bn-view-switch');
        toggle.hidden = !visible;
        for (const button of toggle.querySelectorAll('button')) {
            const filtered = button.dataset.show === 'matches';
            button.setAttribute('aria-pressed', String(filtered === only));
            button.querySelector('span').textContent = filtered ? matches : all;
        }
    }

    function showPairRows() {
        const rows = pairTable.querySelectorAll('tbody tr');
        let matches = 0;
        for (const row of rows) {
            const match = row.classList.contains('bn-match');
            row.hidden = matchesOnly && !match;
            if (match) matches++;
        }
        setSwitch(pair, true, matches, rows.length, matchesOnly);
        pairTable.hidden = !(matchesOnly ? matches : rows.length);
        pairEmpty.hidden = !pairTable.hidden;
    }
    pair.querySelector('.bn-view-switch').addEventListener('click', event => {
        const button = event.target.closest('[data-show]');
        if (!button || !sharing?.both) return;
        matchesOnly = button.dataset.show === 'matches';
        showPairRows();
    });

    async function drawPair(session, data, signal) {
        const groups = await unseal(session.secret, data.both ? data.lists : data.matches);
        const slugs = [...new Set(groups.flat())];
        const names = new Map();
        for (let i = 0; i < slugs.length; i += 100) {
            if (signal.aborted) return;
            const rows = await resolveNames(slugs.slice(i, i + 100), signal);
            for (const row of rows) names.set(profileSlug(row.link), row);
        }
        if (signal.aborted) return;
        const byName = (a, b) => alphabet.compare(names.get(a)?.name || '', names.get(b)?.name || '') || a.localeCompare(b);
        function linkTo(slug) {
            const link = document.createElement('a');
            link.href = names.get(slug).link;
            link.textContent = names.get(slug).name;
            return link;
        }
        pairEmpty.textContent = pair.dataset.empty;
        if (!data.both) {
            const items = groups.flatMap(group => group.sort(byName)).filter(slug => names.has(slug));
            partnerPicks = new Set(items);
            matchedNames = items;
            markPicks();
            pairList.replaceChildren(...items.map(slug => {
                const li = document.createElement('li');
                li.append(linkTo(slug));
                return li;
            }));
            pairList.hidden = !items.length;
            pairEmpty.hidden = !!items.length;
            return;
        }
        // Show mutual picks first. Interleave individual picks by rank, with symmetric ties.
        const [mine, theirs] = groups.map(group => new Map(group.map((slug, i) => [slug, i + 1])));
        const total = slug => (mine.get(slug) || 0) + (theirs.get(slug) || 0);
        const mutual = slug => mine.has(slug) && theirs.has(slug);
        const items = slugs.filter(slug => names.has(slug)).sort((a, b) =>
            Number(mutual(b)) - Number(mutual(a)) || total(a) - total(b) || byName(a, b));
        partnerPicks = new Set(theirs.keys());
        matchedNames = items.filter(mutual);
        markPicks();
        const focusedLink = pairTable.contains(document.activeElement)
            ? document.activeElement.dataset.link || document.activeElement.href : null;
        pairTable.querySelector('tbody').replaceChildren(...items.map(slug => {
            const row = document.createElement('tr');
            row.classList.toggle('bn-match', mutual(slug));
            const label = document.createElement('th');
            label.scope = 'row';
            label.append(linkTo(slug));
            row.append(label);
            const mineCell = row.insertCell();
            if (mine.has(slug)) mineCell.textContent = '#' + mine.get(slug);
            else {
                const save = pair.querySelector('template').content.firstElementChild.cloneNode(true);
                save.hidden = false;
                save.dataset.link = names.get(slug).link;
                save.dataset.name = names.get(slug).name;
                save.setAttribute('aria-label', save.getAttribute('aria-label') + save.dataset.name);
                mineCell.append(save);
            }
            row.insertCell().textContent = theirs.has(slug) ? '#' + theirs.get(slug) : '—';
            return row;
        }));
        showPairRows();
        if (focusedLink) {
            const anchor = [...pairTable.querySelectorAll('a')].find(a => a.href === focusedLink);
            anchor?.focus({preventScroll: true});
        }
    }

    async function refreshPair(change) {
        clearTimeout(pairTimer);
        if (!editor?.paired || panel.hidden || document.hidden || opening) return closePair();
        pairRequest?.abort();
        pairRequest = new AbortController();
        const {signal} = pairRequest;
        const session = editor;
        const connection = session.connection || 'original';
        try {
            if (typeof change === 'boolean') {
                grant.disabled = true;
                clearPair();
                await lists('share_list', session, {allow: change, connection, revision: sharing.revision});
                if (signal.aborted) return;
            }
            const data = await lists('compare', session, {connection});
            if (signal.aborted) return;
            if (session !== editor) return refreshPair();
            if (data.both !== sharing?.both) {
                clearPair();
                matchesOnly = false;
            }
            // Keep focus and avoid resolving the same private names on every poll.
            const signature = JSON.stringify(data);
            sharing = {both: data.both, revision: data.revision};
            grant.checked = data.allowed;
            grant.disabled = false;
            pairStatus.textContent = data.both ? pair.dataset.both : data.allowed ? pair.dataset.wait : pair.dataset.private;
            if (signature !== displayedPair) {
                await drawPair(session, data, signal);
                if (signal.aborted) return;
                displayedPair = signature;
            }
            // A successful save can leave the matches unchanged. Restore the share option too.
            updateChoices();
        } catch (error) {
            if (signal.aborted) return;
            grant.disabled = true;
            pairStatus.textContent = pair.dataset.error;
            clearPair();
            if (error.message === '410' && session === editor) return leaveEditor(labels.inactive);
            if (error.message === '409') {
                try {
                    const state = await lists('state', session);
                    // An explicit action (such as emailing a rotated link) owns its state
                    // refresh. Do not replace its session while that request is in flight.
                    if (!signal.aborted && session === editor && !busy) updateConnection(state);
                } catch { /* Stay closed if access cannot be verified. */ }
            }
        }
        if (!signal.aborted) pairTimer = setTimeout(refreshPair, 10000);
    }
    grant.addEventListener('change', () => refreshPair(grant.checked));
    document.addEventListener('visibilitychange', () => refreshPair());
    window.addEventListener('pagehide', closePair);

    function showList() {
        listHeading.focus({preventScroll: true});
        personal.scrollIntoView({block: 'nearest', behavior: 'instant'});
    }

    // A sticky strip on phones takes only the height of the visible picks.
    const sizeStrip = () => root.style.setProperty('--bn-strip', (compact.matches && favorites.size ? personal.offsetHeight : 0) + 'px');
    if (window.ResizeObserver) new ResizeObserver(sizeStrip).observe(personal);
    compact.addEventListener('change', sizeStrip);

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

    function presentMail(pending, form, names = []) {
        outgoing = pending;
        receipt.hidden = true;
        dialog.querySelector('h2').textContent = form.title;
        dialog.querySelector('#bn-email-note').textContent = form.note;
        dialog.querySelector('label span').textContent = form.label;
        dialog.querySelector('#bn-email-remember').hidden = !pending.session;
        address.setAttribute('aria-describedby', pending.session ? 'bn-email-remember bn-email-status' : 'bn-email-status');
        address.autocomplete = pending.payload.fragment.startsWith('#edit=') ? 'email' : 'off';
        progress.textContent = address.value = '';
        send.textContent = form.button;

        dialog.querySelector('.bn-mail-privacy details').open = false;
        preview.hidden = !names.length;
        preview.open = false;
        preview.querySelector('summary').textContent = names.length === 1 ? messages.one : messages.many.replace('%d', names.length);
        preview.querySelector('ol').replaceChildren(...names.map(name => {
            const item = document.createElement('li');
            item.textContent = name;
            return item;
        }));
        dialog.showModal();
        if (dialog.scrollHeight === dialog.clientHeight) dialog.scrollTop = 0;
        else address.scrollIntoView({block: 'nearest', behavior: 'instant'});
    }

    // Keep the proposed selection in memory until WordPress accepts its edit-link email.
    function startList(entries, trigger) {
        if (dialog.open || opening || editor || !entries.size) return;
        if (browserAccess() && !joining) return openPermanent();
        if (!window.crypto?.subtle || entries.size > 100) {
            showList();
            status.textContent = entries.size > 100 ? labels.limit : labels.secure;
            permanentControls();
            return;
        }
        const session = {secret: joining?.secret || random(), key: random()};
        const payload = {
            fragment: new URL(listLink('edit', session)).hash,
            start: joining ? 'join' : 'create', invite: joining?.key
        };
        const single = !favorites.size && entries.size === 1;
        const title = single ? messages.single.replace('%s', () => entries.values().next().value) : messages.start;
        presentMail({session, payload, entries, trigger}, {
            title: joining ? actionButton('join').textContent : title,
            note: joining ? messages.connectNote : favorites.size ? messages.newNote : messages.startNote,
            label: forms.edit.label,
            button: joining ? actionButton('join').textContent : messages.submit
        });
    }

    function finishList(pending, result) {
        const paired = pending.payload.start === 'join';
        // Keep older, independent device favorites intact when importing them.
        const device = !favorites.size || !!browserAccess()?.device;
        favorites = pending.entries;
        editor = {...pending.session, version: result.version, paired, connection: result.connection, device};
        joining = null;
        rememberAccess();
        rememberTab();
        if (device) rememberDevice();
        watchConnection();
        if (paired) {
            history.replaceState(null, '', location.pathname + location.search);
            refreshPair();
        }
        render();
    }

    function openEmailForm(url, trigger) {
        if (!url || dialog.open) return;
        const fragment = new URL(url).hash;
        const [type, value] = fragment.slice(1).split('=');
        const payload = {fragment};
        if (type === 'join' || type === 'live') payload.key = editor.key;
        let names = [];
        if (['ranked', 'alpha', 'combined'].includes(type)) {
            // Preview only the names in this exact link, never the initials field or unshared favorites.
            const bySlug = new Map(Array.from(favorites, ([link, name]) => [profileSlug(link), name]));
            names = value.split(',').map(slug => bySlug.get(slug));
            if (names.some(name => !name)) return;
        }
        const form = {...forms[type]};
        if (type === 'join' && editor.expires) {
            form.note += ' ' + invitationDeadline();
        }
        presentMail({payload, trigger}, form, names);
    }

    function confirmEmail(pending, result) {
        if (outgoing !== pending) return;
        if (pending.session) finishList(pending, result);
        if (editor && invite && new URL(invite).hash === pending.payload.fragment) {
            editor.sentInvite = editor.pending;
            permanentControls();
        }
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
        send.disabled = cancel.disabled = address.readOnly = true;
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
            if (pending.payload.start === 'join' && response.status === 410) {
                status.textContent = labels.expired;
                dialog.close();
                showList();
                status.scrollIntoView({block: 'center', behavior: 'instant'});
                return;
            }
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
            send.disabled = cancel.disabled = address.readOnly = false;
        }
    });

    function leaveEditor(message, forget = true) {
        receipt.hidden = true;
        permanent.querySelector('.bn-manage').open = false;
        ++accessGeneration;
        closePair();
        clearTimeout(pairingTimer);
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
        editor = joining = null;
        invite = '';
        rememberTab();
        if (/^#(edit|join)=/.test(location.hash)) history.replaceState(null, '', location.pathname + location.search);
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
        watchConnection();
        if (location.hash.startsWith('#edit=')) history.replaceState(null, '', new URL(listLink('edit', editor)).hash);
        status.textContent = labels.rotated + (editor.dirty ? ' ' + labels.dirty : '');
    }

    async function replaceLiveLink() {
        const session = editor;
        let state;
        try {
            state = await lists('rotate_live', session, {connection: session.connection || 'original'});
        } catch (error) {
            // A partner may have replaced it first, or the successful response may have been lost.
            // Read the current link without issuing a second replacement.
            if (error.message === '410') throw error;
            state = await lists('state', session);
            if (state.paired && state.connection === (session.connection || '')) throw error;
        }
        if (session !== editor) return;
        updateConnection(state);
        watchConnection();
        if (!editor.paired) return;
        status.textContent = labels.liveUpdated + (editor.dirty ? ' ' + labels.dirty : '');
    }

    async function cancelInvitation() {
        const session = editor;
        let state;
        try {
            state = await lists('cancel_invite', session, {pending: session.pending});
        } catch (error) {
            if (error.message === '410') throw error;
            state = await lists('state', session);
            if (state.pending === session.pending) throw error;
        }
        if (editor !== session) return;
        updateConnection(state);
        const notice = state.paired ? labels.accepted : state.waiting ? labels.replaced : labels.canceled;
        status.textContent = notice + (editor.dirty ? ' ' + labels.dirty : '');
    }

    async function permanentAction(action) {
        if (busy || opening) return;
        if (action === 'create' || action === 'join') return startList(new Map(favorites), actionButton(action));
        if (action === 'cancel_invite' && (!editor?.pending || !window.confirm(labels.cancelConfirm))) return;
        if (action === 'rotate_live' && (!editor?.paired || !window.confirm(labels.liveConfirm))) return;
        if (action === 'rotate' && (!editor || !window.confirm(labels.rotateConfirm))) return;
        if (action === 'delete' && (!editor || !window.confirm(labels.deleteConfirm))) return;
        if (action === 'disconnect' && !window.confirm(labels.confirm)) return;
        if (action === 'exit' && editor?.dirty && !window.confirm(labels.discard)) return;
        receipt.hidden = true;
        busy = true;
        status.textContent = action === 'save' ? labels.saving : '';
        permanentControls();
        try {
            if (action === 'cancel_invite') {
                await cancelInvitation();
                return;
            }
            if (action === 'rotate_live') {
                await replaceLiveLink();
                return;
            }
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
            if (action === 'exit') {
                if (joining) {
                    leaveEditor('', false);
                    await openPermanent();
                } else leaveEditor(labels.signedOut);
                return;
            }
            if (['edit', 'email_invite', 'partner'].includes(action)) {
                if (action === 'partner') {
                    // The other person may have replaced the link since the last refresh.
                    const session = editor;
                    const state = await lists('state', session);
                    if (session !== editor) return;
                    updateConnection(state);
                    if (!editor.paired) return;
                }
                const url = action === 'email_invite' ? invite : listLink(action === 'partner' ? 'live' : 'edit', editor);
                openEmailForm(url, actionButton(action));
                return;
            }
            if (action === 'disconnect') {
                const session = editor;
                const result = await lists('disconnect', session, {connection: session.connection || 'original'});
                if (session !== editor) return;
                updateConnection(result);
                watchConnection();
                return;
            }
            if (action === 'invite') {
                const token = random();
                const session = editor;
                const result = await lists('invite', session, {invite: token});
                if (session !== editor) return;
                editor = {...session, waiting: true, pending: result.pending, expires: result.expires};
                rememberTab();
                watchConnection();
                invite = listLink('join', {secret: editor.secret, key: token});
                permanentControls();
                openEmailForm(invite, actionButton('email_invite'));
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
            editor = {...session, connection: result.connection, version: result.version, paired: result.paired,
                dirty: JSON.stringify(slugs) !== JSON.stringify(slugsOf())};
            rememberTab();
            status.textContent = editor.dirty ? labels.saving : labels.saved;
            if (!editor.dirty && (editor.paired || session.paired)) refreshPair();
        } catch (error) {
            if (action === 'save') syncQueued = false;
            if (error.message === '410' && editor) return leaveEditor(labels.inactive);
            status.textContent = ({409: labels.conflict, 410: labels.expired})[error.message] || labels.error;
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
        const explicit = /^#(edit|join)=([a-f0-9]{64})\.([a-f0-9]{64})$/.exec(hash);
        const session = explicit ? {secret: explicit[2], key: explicit[3]} :
            (!editor && !joining ? browserAccess() : null);
        const generation = ++accessGeneration;
        if (opening) {
            opening = false;
            list.inert = false;
            render();
        }
        panel.hidden = hash.startsWith('#live=');
        if (skipResults) skipResults.hidden = panel.hidden;
        root.classList.toggle('bn-live-only', panel.hidden);
        paired.hidden = !editor?.paired || panel.hidden;
        for (const heart of document.querySelectorAll('.bn-heart')) heart.hidden = panel.hidden;
        if (panel.hidden) {
            closePair();
            return;
        }
        if (!session) {
            if (editor?.paired) refreshPair();
            if (/^#(edit|join)=/.test(hash)) {
                showList();
                status.textContent = labels.error;
                permanentControls();
            }
            return;
        }
        closePair();
        opening = true;
        for (const heart of document.querySelectorAll('.bn-heart')) heart.disabled = true;
        list.replaceChildren();
        list.inert = true;
        status.textContent = '';
        permanentControls();
        if (explicit?.[1] === 'edit') showList();
        try {
            if (explicit?.[1] === 'join') {
                if (editor?.secret === session.secret) throw new Error('Already connected');
                joining = session;
                // Switching invitations in this tab must preserve device favorites.
                if (editor) {
                    editor = null;
                    favorites = new Map();
                    loadDeviceFavorites();
                }
                showList();
            } else {
                const data = await lists('read', session);
                const [slugs] = await unseal(session.secret, [data.items]);
                const rows = slugs.length ? await resolveNames(slugs) : [];
                if (generation !== accessGeneration || hash !== location.hash) return;
                editor = {...session, connection: data.connection, paired: data.paired, waiting: data.waiting, pending: data.pending, expires: data.expires, version: data.version};
                rememberAccess();
                watchConnection();
                joining = null;
                favorites = new Map(rows.map(row => [row.link, row.name]));
                if (rows.length !== slugs.length) status.textContent = labels.error;
            }
            invite = '';
            rememberTab();
        } catch (error) {
            if (hash !== location.hash || generation !== accessGeneration) return;
            if (explicit?.[1] !== 'join' && ['404', '410'].includes(error.message)) {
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
                refreshPair();
            }
        }
    }

    async function resolveNames(slugs, signal) {
        const response = await fetch(labels.api.replace('/lists', '/resolve'), {
            method: 'POST', credentials: 'omit', signal,
            headers: {'Content-Type': 'application/json'}, body: JSON.stringify({slugs})
        });
        if (!response.ok) throw new Error('Lookup failed');
        return response.json();
    }

    function matchesHelp() {
        const hints = shareHelp.dataset;
        if (incoming) return shared.hidden ? hints.checking : hints.ranked;
        if (editor.dirty) return hints.saving;
        if (pairStatus.textContent === pair.dataset.error) return pair.dataset.error;
        if (!displayedPair) return hints.checking;
        return hints.common;
    }

    function updateChoices() {
        // A ranked copy can be compared without connecting the two lists permanently.
        const canCompare = incoming
            ? ['ranked', 'names'].includes(incoming) && (shared.hidden || snapshotCards.length > 0)
            : !!editor?.paired;
        if (!incoming) combined = editor?.dirty ? '' : snapshot('combined', matchedNames);
        if (canCompare && !combinedOption.parentNode) mode.append(combinedOption);
        if (!canCompare && combinedOption.parentNode) {
            // Removing a selected option normally selects the full list. Require a new choice instead.
            if (combinedOption.selected) {
                mode.prepend(chooseFormat);
                chooseFormat.selected = true;
            }
            combinedOption.remove();
        }
        if (mode.value) chooseFormat.remove();
        combinedOption.disabled = !combined;
        permanentControls();
        share.hidden = !favorites.size || !!joining || opening;
        const selectedMode = mode.value;
        // A disabled option cannot be selected to reveal its explanation.
        shareHelp.hidden = !canCompare || !combinedOption.disabled;
        if (!shareHelp.hidden) {
            const reason = matchesHelp();
            if (shareHelp.textContent !== reason) shareHelp.textContent = reason;
            mode.setAttribute('aria-describedby', shareHelp.id);
        } else {
            mode.removeAttribute('aria-describedby');
        }
        let url = selectedMode === 'combined' ? combined : '';
        if (selectedMode === 'alpha') {
            const sorted = [...favorites].sort((a, b) => alphabet.compare(a[1], b[1]));
            url = snapshot('alpha', sorted.map(([link]) => profileSlug(link)));
        } else if (selectedMode === 'ranked') {
            url = snapshot('ranked', Array.from(favorites.keys(), profileSlug));
        }
        updateShare(share, url);
        email.disabled = !url;
        if (matchShare && !shared.hidden) {
            const preview = matchShare.querySelector('.bn-preview');
            preview.hidden = !combined;
            if (combined) preview.href = combined;
            else preview.removeAttribute('href');
            matchShare.hidden = !combined;
            updateShare(matchShare, combined);
        }
    }
    mode.addEventListener('change', () => {
        receipt.hidden = true;
        updateChoices();
    });

    email.addEventListener('click', () => openEmailForm(shareUrls.get(share), email));
    if (matchShare) {
        const matchesButton = matchShare.querySelector('button');
        matchesButton.addEventListener('click', () => openEmailForm(shareUrls.get(matchShare), matchesButton));
    }

    // Resolve shared snapshots and refresh the matches-only view without moving focus.
    let liveTimer;
    let lastLive = '';
    async function openSharedList(refresh = false) {
        clearTimeout(liveTimer);
        const live = /^#live=([a-f0-9]{64})(?:\.([a-f0-9]{64}))?$/.exec(location.hash);
        const fragment = /^#(names|ranked|alpha|combined)=(.*)$/.exec(location.hash);
        if (!live) lastLive = '';
        request?.abort();
        if (!refresh) {
            incoming = live ? 'combined' : fragment?.[1] || '';
            shared.hidden = true;
            combined = '';
            updateChoices();
            shared.querySelector('.bn-quit-copy').hidden = !!live;
            copyMatchesOnly = false;
        }
        if (!fragment && !live) return;
        shared.querySelector('h2').textContent = shared.dataset[incoming] || shared.dataset.title;
        let slugs = live ? [] : [...new Set(fragment[2].split(','))];
        const grid = shared.querySelector('.bn-grid');
        const message = shared.querySelector('[role=status]');
        function clearGrid() {
            snapshotCards = [];
            grid.replaceChildren();
            message.textContent = '';
        }
        const controller = new AbortController();
        request = controller;
        try {
            let groups;
            if (live) {
                const encrypted = await lists('matches', {secret: live[1]}, {connection: live[2]});
                if (controller.signal.aborted) return;
                liveTimer = setTimeout(() => openSharedList(true), 30000);
                const signature = JSON.stringify(encrypted);
                if (refresh && signature === lastLive) return;
                groups = await unseal(live[1], encrypted);
                if (controller.signal.aborted) return;
                slugs = groups.flat();
                lastLive = signature;
            }
            clearGrid();
            if (!slugs.every(slug => validSlug.test(slug))) throw new Error('Invalid list');
            const positions = new Map(slugs.map((slug, i) => [slug, i + 1]));
            const rows = document.createDocumentFragment();
            for (let i = 0; i < slugs.length; i += 100) {
                const names = await resolveNames(slugs.slice(i, i + 100), controller.signal);
                if (groups) {
                    const titles = new Map(names.map(row => [profileSlug(row.link), row.name]));
                    const order = groups.flatMap(group => group.sort((a, b) =>
                        alphabet.compare(titles.get(a), titles.get(b)) || a.localeCompare(b)));
                    names.sort((a, b) => order.indexOf(profileSlug(a.link)) - order.indexOf(profileSlug(b.link)));
                }
                for (const {name, link} of names) {
                    const row = shared.querySelector('template').content.cloneNode(true);
                    const rank = live ? rows.childElementCount + 1 : positions.get(profileSlug(link)) ?? rows.childElementCount + 1;
                    row.querySelector('.bn-result').dataset.partnerRank = rank;
                    row.querySelector('.bn-partner').textContent = '#' + rank;
                    row.querySelector('.bn-sender-rank').textContent = '#' + rank;
                    const anchor = row.querySelector('a');
                    anchor.href = link;
                    anchor.textContent = name;
                    const heart = row.querySelector('button');
                    heart.dataset.name = name;
                    heart.dataset.link = link;
                    heart.setAttribute('aria-label', heart.getAttribute('aria-label') + name);
                    rows.append(row);
                }
            }
            if (controller.signal.aborted) return;
            if (!slugs.length && live) message.textContent = shared.querySelector('.bn-comparison').dataset.none;
            else if (!rows.childElementCount) throw new Error('Empty list');
            if (rows.childElementCount < slugs.length) message.textContent = shared.dataset.missing;
            // A static NodeList keeps the original order even after the cards move.
            snapshotCards = rows.querySelectorAll('.bn-result');
            grid.append(rows);
        } catch (error) {
            if (controller.signal.aborted) return;
            clearGrid();
            lastLive = '';
            const revoked = live && error.message === '410';
            if (live) {
                clearTimeout(liveTimer);
                if (!revoked) liveTimer = setTimeout(() => openSharedList(true), 30000);
            }
            message.textContent = revoked ? labels.revoked : shared.dataset.error;
        }
        shared.hidden = false;
        render();
        if (!refresh) {
            const heading = shared.querySelector('h2');
            heading.focus({preventScroll: true});
            heading.scrollIntoView({block: 'start', behavior: 'instant'});
        }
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

    // Compare exact profile links locally, preserving the spelling and order in the snapshot.
    function compareFavorites() {
        const summary = shared.querySelector('.bn-comparison');
        const grid = shared.querySelector('.bn-grid');
        const ranks = new Map(Array.from(favorites.keys(), (link, i) => [link, i + 1]));
        const alphabetical = incoming === 'alpha';
        const frozen = incoming === 'combined';
        const mutual = [];
        const remaining = [];
        for (const card of snapshotCards) {
            const {link, name} = card.querySelector('.bn-heart').dataset;
            const rank = ranks.get(link);
            const match = frozen || rank !== undefined;
            card.hidden = copyMatchesOnly && !match;
            card.classList.toggle('bn-match', match);
            card.querySelector('.bn-match-label').hidden = !match;
            card.querySelector('.bn-sender-rank').hidden = alphabetical || (match && !frozen);
            card.querySelector('.bn-ranks').hidden = !match || alphabetical || frozen;
            if (frozen) continue;
            if (match) {
                card.querySelector('.bn-yours').textContent = '#' + rank;
                mutual.push({card, link, name, total: rank + Number(card.dataset.partnerRank)});
            } else {
                remaining.push(card);
            }
        }
        // Partners may open each other's lists in either direction. Use a symmetric tie-break.
        mutual.sort((a, b) => a.total - b.total || alphabet.compare(a.name, b.name) || a.link.localeCompare(b.link));
        shared.querySelector('.bn-rank-note').hidden = alphabetical || mutual.length < 2;

        // Keep keyboard and screen reader order consistent with the visible grid.
        const ordered = incoming === 'names' ? mutual.map(item => item.card).concat(remaining) : [...snapshotCards];
        if (ordered.some((card, index) => card !== grid.children[index])) {
            const active = document.activeElement;
            const restoreFocus = grid.contains(active);
            const keyboard = active.matches(':focus-visible');
            grid.replaceChildren(...ordered);
            if (restoreFocus) active.focus({preventScroll: !keyboard});
        }
        // Encode only the resulting order. Neither list's private entries are needed.
        if (!frozen && !alphabetical) {
            combined = snapshot('combined', mutual.map(item => profileSlug(item.link)));
        }
        const matches = mutual.length;
        setSwitch(shared, !frozen && snapshotCards.length > 0, matches, snapshotCards.length, copyMatchesOnly);
        const labels = summary.dataset;
        let text = '';
        if (!frozen && ordered.length) {
            if (!favorites.size) text = labels.empty;
            else if (!matches) text = labels.none;
            else text = matches === 1 ? labels.one : labels.many.replace('%d', matches);
        }
        if (summary.textContent !== text) summary.textContent = text;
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
        if (selected && selected !== handle) moveName(position(selected), position(handle));
        else selectRank(selected ? null : handle);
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
        panel.classList.toggle('bn-previewing', !!extra.value.trim());
        combined = '';
        for (const button of document.querySelectorAll('.bn-heart')) {
            button.hidden = location.hash.startsWith('#live=');
            button.disabled = false;
            button.setAttribute('aria-pressed', favorites.has(button.dataset.link));
        }
        if (shared && !shared.hidden) compareFavorites();
        updateChoices();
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
            const mutual = document.createElement('span');
            mutual.className = 'bn-mutual-label';
            mutual.textContent = pair.dataset.match;
            row.append(rank, initials, profile, mutual, remove);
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
    if (!/^#(edit|join|live)=/.test(location.hash)) {
        try {
            const tab = JSON.parse(sessionStorage.getItem(tabKey));
            const access = browserAccess();
            if (access && tab?.browser === access.browser && tab?.entries) {
                editor = {...access, version: tab.version, dirty: true};
                favorites = new Map(tab.entries);
                status.textContent = labels.dirty;
            }
            joining = tab?.joining || null;
        } catch { /* No active tab session. */ }
    }
    window.addEventListener('hashchange', () => {
        openPermanent();
        if (shared) openSharedList();
    });
    if (shared) {
        shared.querySelector('.bn-view-switch').addEventListener('click', event => {
            const option = event.target.closest('[data-show]');
            if (!option) return;
            copyMatchesOnly = option.dataset.show === 'matches';
            compareFavorites();
        });
        shared.querySelector('.bn-quit-copy').addEventListener('click', () => {
            history.replaceState(null, '', location.pathname + location.search);
            openSharedList();
            (paired.hidden ? listHeading : pair.querySelector('h2')).focus();
        });
        openSharedList();
    }
    extra.addEventListener('input', render);
    function checkBrowserAccess() {
        if (editor && editor.browser !== browserAccess()?.browser) leaveEditor(labels.signedOut, false);
    }
    window.addEventListener('pageshow', event => {
        if (event.persisted) { checkBrowserAccess(); refreshPair(); }
        load();
        render();
    });
    window.addEventListener('storage', event => {
        if (event.key === accessKey || event.key === null) {
            if (opening && !browserAccess()) leaveEditor(labels.signedOut, false);
            else checkBrowserAccess();
            if (!editor && !joining && !opening && browserAccess()) openPermanent();
        }
        if (event.key === key) { load(); render(); }
    });
    watchConnection();
    panel.hidden = false;
    load();
    render();
    openPermanent();
    if (editor?.dirty && !opening && !panel.hidden) permanentAction('save');
})();
