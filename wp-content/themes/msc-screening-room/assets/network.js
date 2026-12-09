(() => {
    const button = document.querySelector('.menu-toggle');
    const nav = document.querySelector('#network-navigation');
    if (!button || !nav) return;
    const mobile = matchMedia('(max-width: 760px)');
    const setOpen = open => {
        button.setAttribute('aria-expanded', String(open));
        nav.classList.toggle('is-open', open);
    };
    const resizeMenu = () => {
        if (!mobile.matches && document.activeElement === button) {
            nav.querySelector('a, input')?.focus();
        }
        button.hidden = !mobile.matches;
        setOpen(mobile.matches && nav.contains(document.activeElement));
    };
    button.addEventListener('click', () => setOpen(button.getAttribute('aria-expanded') !== 'true'));
    button.closest('.network-masthead').addEventListener('keydown', event => {
        if (event.key !== 'Escape' || button.getAttribute('aria-expanded') !== 'true') return;
        setOpen(false);
        button.focus();
    });
    mobile.addEventListener('change', resizeMenu);
    resizeMenu();
    nav.classList.add('is-collapsible');
})();
