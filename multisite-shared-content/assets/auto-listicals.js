(() => {
    const form = document.getElementById('msc-listical-builder');
    if (!form) return;
    const fields = form.elements;
    const sync = () => {
        const game = fields.type.value === 'msc_game';
        form.querySelectorAll('[data-for]').forEach(group => {
            group.hidden = {screen: game, game: !game, custom: fields.window.value !== 'custom'}[group.dataset.for];
            group.querySelectorAll('input, select').forEach(control => control.disabled = group.hidden);
        });
        for (const option of fields.source.options) {
            option.hidden = option.disabled = game && ['imdb', 'rotten_tomatoes'].includes(option.value);
        }
        if (fields.source.selectedOptions[0]?.disabled) fields.source.value = 'metacritic';
        const max = ['imdb', 'editorial'].includes(fields.source.value) ? 10 : 100;
        document.getElementById('msc-scale').textContent = '/ ' + max;
        document.getElementById('msc-max-scale').textContent = '/ ' + max;
        fields.minimum.max = fields.maximum.max = max;
    };
    const confirm = document.getElementById('msc-listical-confirm');
    const invalidate = () => {
        if (!confirm) return;
        confirm.querySelector('button').disabled = true;
        document.querySelector('.msc-listical-stale').hidden = false;
    };
    const changed = ({target}) => {
        if (target === fields.year && fields.year.value) fields.decade.value = '';
        if (target === fields.decade && fields.decade.value) fields.year.value = '';
        invalidate();
        sync();
    };
    form.addEventListener('input', changed);
    form.addEventListener('change', changed);
    // A field can change while the admin footer and this script are still loading.
    if (confirm && [...form.querySelectorAll('select, input:not([type=hidden])')].some(field =>
        field.value !== (field.options
            ? ([...field.options].find(option => option.defaultSelected) || field.options[0])?.value
            : field.defaultValue)
    )) invalidate();
    sync();
    confirm?.addEventListener('submit', () => { confirm.querySelector('button').disabled = true; });
})();
