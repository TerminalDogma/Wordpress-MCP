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
        fields.minimum.max = max;
    };
    const confirm = document.getElementById('msc-listical-confirm');
    form.addEventListener('input', ({target}) => {
        if (target === fields.year && fields.year.value) fields.decade.value = '';
        if (target === fields.decade && fields.decade.value) fields.year.value = '';
        if (confirm) {
            confirm.querySelector('button').disabled = true;
            document.querySelector('.msc-listical-stale').hidden = false;
        }
        sync();
    });
    form.addEventListener('change', sync);
    sync();
    confirm?.addEventListener('submit', () => { confirm.querySelector('button').disabled = true; });
})();
