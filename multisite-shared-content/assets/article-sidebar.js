(() => {
    const form = document.querySelector('#msc-side-form');
    const list = form.querySelector('ol');
    const palette = [...form.querySelectorAll('[data-add]')];
    const save = form.querySelector('[type=submit]');
    const status = form.querySelector('[role=status]');
    const field = (item, key) => item.querySelector('[data-key="' + key + '"]');
    const action = (item, name) => item.querySelector('[data-do="' + name + '"]');
    const rows = () => [...list.children];

    function summary(item) {
        const name = item.querySelector('strong');
        const heading = field(item, 'heading');
        if (!heading) return;
        const category = field(item, 'category');
        heading.placeholder = category?.selectedOptions[0]?.textContent || item.dataset.label;
        name.textContent = heading.value.trim() || (category?.value ? heading.placeholder : item.dataset.label);
        item.querySelector('small').textContent = [item.dataset.label, field(item, 'limit').value + ' items',
            field(item, 'style').selectedOptions[0].textContent].join(' · ');
    }

    function update(message) {
        const items = rows();
        items.forEach((item, i) => {
            action(item, 'up').disabled = i === 0;
            action(item, 'down').disabled = i === items.length - 1;
            item.setAttribute('aria-label', item.dataset.label + ', ' + (i + 1) + ' of ' + items.length);
        });
        for (const button of palette) {
            button.disabled = items.length >= Number(list.dataset.limit) ||
                (button.dataset.add.startsWith('rail_') && items.some(item => item.dataset.type === button.dataset.add));
        }
        form.querySelector('#msc-side-empty').hidden = items.length > 0;
        status.textContent = message;
    }

    function toggle(item, open) {
        item.querySelector('.msc-side-fields').hidden = !open;
        const edit = action(item, 'edit');
        edit.textContent = open ? 'Done' : 'Edit';
        edit.setAttribute('aria-expanded', String(open));
    }

    function append(row, open = false) {
        const item = document.querySelector('#msc-side-row').content.firstElementChild.cloneNode(true);
        const fields = item.querySelector('.msc-side-fields');
        item.dataset.type = row.type;
        const choice = palette.find(button => button.dataset.add === row.type);
        if (!choice) return;
        item.dataset.label = choice.textContent.trim();
        item.querySelector('strong').textContent = item.dataset.label;
        if (row.type.startsWith('rail_')) {
            action(item, 'edit').remove();
            fields.remove();
            item.querySelector('small').textContent = 'Advertisement';
        } else {
            if (row.type !== 'category') field(item, 'category').parentElement.remove();
            field(item, 'heading').value = row.heading || '';
            field(item, 'limit').value = row.limit || 6;
            field(item, 'style').value = row.style || 'cards';
            if (row.category) field(item, 'category').value = row.category;
            fields.addEventListener('input', () => summary(item));
            summary(item);
            toggle(item, open);
        }
        list.append(item);
        return item;
    }

    list.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        const item = button.closest('li');
        const command = button.dataset.do;
        if (command === 'edit') {
            toggle(item, item.querySelector('.msc-side-fields').hidden);
            return;
        }
        if (command === 'remove') {
            const next = item.nextElementSibling || item.previousElementSibling;
            item.remove();
            update(item.dataset.label + ' removed.');
            (next ? action(next, 'remove') : save).focus();
            return;
        }
        if (command === 'up') item.previousElementSibling.before(item);
        else item.nextElementSibling.after(item);
        update(item.dataset.label + ' moved to position ' + (rows().indexOf(item) + 1) + '.');
        (button.disabled ? action(item, command === 'up' ? 'down' : 'up') : button).focus();
    });

    for (const button of palette) {
        button.addEventListener('click', () => {
            const item = append({type: button.dataset.add}, true);
            update(item.dataset.label + ' added.');
            (field(item, 'category') || field(item, 'heading') || action(item, 'remove')).focus();
        });
    }
    form.querySelector('#msc-side-reset').addEventListener('click', event => {
        list.replaceChildren();
        JSON.parse(event.currentTarget.dataset.defaults).forEach(row => append(row));
        update('Defaults restored. Save to apply them.');
    });
    form.addEventListener('submit', event => {
        const modules = [];
        for (const item of rows()) {
            const row = {type: item.dataset.type};
            for (const input of item.querySelectorAll('[data-key]')) {
                const key = input.dataset.key;
                if (key === 'category' && !input.value) {
                    event.preventDefault();
                    toggle(item, true);
                    status.textContent = 'Choose a category for this feed.';
                    input.focus();
                    return;
                }
                row[key] = ['category', 'limit'].includes(key) ? Number(input.value) : input.value;
            }
            modules.push(row);
        }
        form.elements.modules.value = JSON.stringify(modules);
    });
    JSON.parse(form.elements.modules.value).forEach(row => append(row));
    jQuery(list).sortable({handle: '.msc-drag', axis: 'y', update: () => update('Sidebar order updated.')});
    update('');
    save.disabled = false;
})();
