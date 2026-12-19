(() => {
    const get = key => document.getElementById('msc-menu-' + key);
    const board = get('board'), tree = get('tree'), form = get('item'), save = get('save');
    const type = get('type'), query = get('query'), target = get('target'), url = get('url');
    const label = get('label'), parent = get('parent'), error = get('error');
    const model = JSON.parse(board.dataset.menu);
    const menus = model.items;
    const changes = {};
    const buttons = board.querySelectorAll('[data-area]');
    let area = 'main', editing = null, request = 0, timer, suggested = '', dirty = false;
    let match = model.match;

    function entries(list, owner = null, level = 1) {
        return list.flatMap((item, index) => [
            {item, list, index, owner, level}, ...entries(item.children, item, level + 1)
        ]);
    }
    const rows = () => entries(menus[area]);
    const height = item => 1 + Math.max(0, ...item.children.map(height));
    const say = text => get('feedback').textContent = text;
    const changed = text => {
        changes[area] = menus[area];
        say(text + ' Save menu to publish your changes.');
    };
    const find = item => rows().find(entry => entry.item === item);

    function render() {
        buttons.forEach(button => {
            button.hidden = match && button.dataset.area === 'home';
            button.setAttribute('aria-pressed', String(button.dataset.area === area));
        });
        get('help').textContent = match
            ? 'The homepage follows the main menu. Your separate homepage menu is kept for later.'
            : 'Edit each menu independently. Save menu applies changes to both tabs.';
        function draw(list, level) {
            const ol = document.createElement('ol');
            list.forEach((item, i) => {
                const li = get('row').content.firstElementChild.cloneNode(true);
                li.menuItem = item;
                const card = li.firstElementChild;
                card.classList.toggle('is-editing', item === editing);
                card.querySelector('strong').textContent = item.label;
                const issue = item.type === 'section' ? (!item.children.length && 'Add a child item') : (!item.url && 'Destination unavailable');
                const hint = card.querySelector('small');
                card.classList.toggle('has-error', !!issue);
                hint.textContent = issue || [model.types[item.type], item.name !== item.label && item.type !== 'section' && item.name].filter(Boolean).join(' · ');
                hint.title = item.url || hint.textContent;
                const control = cmd => card.querySelector('[data-cmd=' + cmd + ']');
                control('up').disabled = !i;
                control('down').disabled = i === list.length - 1;
                control('left').disabled = level === 1;
                control('right').disabled = !i || level + height(item) > model.depth;
                if (item.children.length) li.append(draw(item.children, level + 1));
                ol.append(li);
            });
            jQuery(ol).sortable({
                handle: '.dashicons-menu', items: '> li', axis: 'y',
                update() {
                    list.splice(0, list.length, ...Array.from(ol.children, el => el.menuItem));
                    changed('Order updated.');
                    render();
                }
            });
            return ol;
        }
        jQuery(tree).find('.ui-sortable').sortable('destroy');
        tree.replaceChildren(draw(menus[area], 1));
        if (!menus[area].length) tree.append('Add at least one menu item or restore the defaults.');
        const selected = parent.selectedOptions[0]?.menuItem;
        parent.replaceChildren(new Option('Top level', ''));
        const excluded = editing ? entries([editing]).map(row => row.item) : [];
        for (const {item, level} of rows()) {
            if (excluded.includes(item) || level + (editing ? height(editing) : 1) > model.depth) continue;
            const option = new Option('— '.repeat(level - 1) + item.label, String(parent.options.length));
            option.menuItem = item;
            parent.add(option);
            if (item === selected) option.selected = true;
        }
    }

    function suggest(text) {
        if (!label.value || label.value === suggested) label.value = text;
        suggested = text;
    }
    function options(results, current) {
        target.replaceChildren(new Option(results.length ? 'Choose a destination' : 'No matches found', ''));
        for (const result of results) {
            const opt = new Option(result.name + (result.hint ? ' — ' + result.hint : ''), result.value);
            opt.dataset.title = result.name;
            target.add(opt);
        }
        if (current && !results.some(result => result.value === current.value) && current.url) {
            const opt = new Option(current.name, current.value);
            opt.dataset.title = current.name;
            target.add(opt);
        }
        if (current) target.value = current.value;
    }
    function search(current = null) {
        clearTimeout(timer);
        const sequence = ++request;
        target.replaceChildren(new Option('Searching…', ''));
        timer = setTimeout(async () => {
            const params = new URLSearchParams({action: 'msc_menu_search', kind: type.value, q: query.value, _ajax_nonce: model.nonce});
            try {
                const response = await fetch(window.ajaxurl + '?' + params);
                const result = await response.json();
                if (request !== sequence) return;
                if (!result.success) throw new Error();
                options(result.data, current);
            } catch {
                if (request === sequence) target.replaceChildren(new Option('Search failed. Try again.', ''));
            }
        }, query.value ? 220 : 0);
    }
    function fields(current = null) {
        clearTimeout(timer);
        request++;
        const kind = type.value;
        const lookup = /^(post|tax):/.test(kind);
        query.parentElement.hidden = !lookup;
        query.value = '';
        url.parentElement.hidden = kind !== 'url';
        url.value = kind === 'url' && current ? current.value : '';
        target.parentElement.hidden = !lookup && !['archive', 'anchor'].includes(kind);
        error.textContent = '';
        get('hint').textContent = ({
            section: 'Add a heading first, then choose it as the parent of the links in its submenu.',
            anchor: 'Jump to a homepage section. Only sections with content are displayed.',
            archive: 'Link to a listing such as Movies. Choose Movie instead to link to a single title.',
            url: 'Use an https:// address, a path starting with / or an anchor starting with #.'
        })[kind] || 'Search published destinations on this site. Refine your search for more matches.';
        if (kind === 'home') get('hint').textContent = 'Link to this site’s homepage.';
        if (lookup) search(current);
        else if (!target.parentElement.hidden) {
            options(Object.entries(model[kind]).map(([value, name]) => ({value, name})), current);
        }
        if (!current) suggest(kind === 'home' ? 'Home' : '');
    }
    function edit(item = null) {
        editing = item;
        dirty = false;
        form.reset();
        form.querySelector('h2').textContent = item ? 'Edit menu item' : 'Add menu item';
        form.querySelector('[type=submit]').textContent = item ? 'Apply changes' : 'Add item';
        get('cancel').hidden = !item;
        type.value = item && model.types[item.type] ? item.type : 'section';
        suggested = item?.name || '';
        label.value = item?.label || '';
        fields(item);
        parent.selectedIndex = 0;
        render();
        if (item) {
            const owner = find(item).owner;
            for (const opt of parent.options) if (opt.menuItem === owner) opt.selected = true;
            label.focus();
        }
    }
    function pending() {
        if (!editing && !dirty) return false;
        error.textContent = 'Apply or cancel the current item first.';
        form.scrollIntoView({block: 'nearest'});
        return true;
    }
    form.addEventListener('input', () => { dirty = true; get('cancel').hidden = false; });
    type.addEventListener('change', () => fields());
    query.addEventListener('input', () => search());
    query.addEventListener('keydown', event => { if (event.key === 'Enter') event.preventDefault(); });
    target.addEventListener('change', () => suggest(target.selectedOptions[0]?.dataset.title || ''));
    get('cancel').addEventListener('click', () => edit());
    form.addEventListener('submit', event => {
        event.preventDefault();
        const value = type.value === 'url' ? url.value.trim() : target.parentElement.hidden ? '' : target.value;
        if (!label.value.trim()) { error.textContent = 'Enter a menu label.'; return; }
        if (!target.parentElement.hidden && !value) { error.textContent = 'Choose a destination.'; return; }
        if (type.value === 'url' && (!/^(https?:\/\/[^/]|\/(?!\/)|#.)/i.test(value) || /[\s\\]/.test(value))) {
            error.textContent = 'Enter a valid URL, path or anchor.'; return;
        }
        if (!editing && rows().length >= model.limit) { error.textContent = 'This menu is full.'; return; }
        const owner = parent.selectedOptions[0]?.menuItem;
        const list = owner ? owner.children : menus[area];
        const item = editing || {children: []};
        const old = editing && find(editing);
        const name = !target.parentElement.hidden ? target.selectedOptions[0].dataset.title : value || label.value.trim();
        Object.assign(item, {label: label.value.trim(), type: type.value, value, name, url: type.value === 'section' ? '' : value || '/'});
        if (old && old.list !== list) old.list.splice(old.index, 1);
        if (!old || old.list !== list) list.push(item);
        changed(item.label + (editing ? ' updated.' : ' added.'));
        edit();
        type.focus();
    });
    tree.addEventListener('click', event => {
        const control = event.target.closest('[data-cmd]');
        if (!control || pending()) return;
        const {item, list, index, owner} = find(control.closest('li').menuItem);
        const cmd = control.dataset.cmd;
        if (cmd === 'edit') { edit(item); return; }
        list.splice(index, 1);
        if (cmd === 'trash') list.splice(index, 0, ...item.children);
        if (cmd === 'up') list.splice(index - 1, 0, item);
        if (cmd === 'down') list.splice(index + 1, 0, item);
        if (cmd === 'right') list[index - 1].children.push(item);
        if (cmd === 'left') {
            const row = find(owner);
            row.list.splice(row.index + 1, 0, item);
        }
        changed(item.label + (cmd === 'trash' ? ' removed. Any children moved up a level.' : ' moved.'));
        render();
        const li = [...tree.querySelectorAll('li')].find(el => el.menuItem === item);
        (li?.querySelector('[data-cmd=' + cmd + ']:enabled') || li?.querySelector('[data-cmd=edit]') || type).focus();
    });
    buttons.forEach(button => button.addEventListener('click', () => {
        if (pending()) return;
        area = button.dataset.area;
        edit();
    }));
    board.querySelectorAll('[name=mode]').forEach(radio => {
        radio.checked = (radio.value === 'match') === match;
        radio.addEventListener('change', () => {
            if (pending()) {
                board.querySelector('[value=' + (match ? 'match' : 'separate') + ']').checked = true;
                return;
            }
            match = radio.value === 'match';
            area = match ? 'main' : 'home';
            edit();
            say('Save menu to apply the homepage setting.');
        });
    });
    get('restore').addEventListener('click', () => {
        if (pending()) return;
        menus[area] = structuredClone(model.defaults[area]);
        changes[area] = null;
        edit();
        say('Defaults loaded for this tab. Save menu to restore the original navigation.');
    });
    save.addEventListener('submit', event => {
        if (pending()) { event.preventDefault(); return; }
        for (const [key, list] of Object.entries(changes)) {
            if (list === null) continue;
            const invalid = entries(list).find(({item}) => item.type === 'section' ? !item.children.length : !item.url);
            if (!list.length || invalid) {
                event.preventDefault();
                const menu = key === 'home' ? 'Homepage menu' : 'Main menu';
                say(menu + ' — ' + (invalid ? 'Check “' + invalid.item.label + '”. Each section needs a child and each link needs a destination.' : 'Add a link or restore defaults.'));
                return;
            }
        }
        save.elements.items.value = JSON.stringify({...changes, match});
    });
    edit();
    save.querySelector('[type=submit]').disabled = false;
})();
