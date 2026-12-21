(() => {
    const form = document.getElementById('msc-csv-confirm');
    if (!form) return;
    form.addEventListener('submit', () => { form.querySelector('button').disabled = true; });
    if (document.querySelector('.msc-csv-card progress')) form.requestSubmit();
})();
