document.querySelectorAll('.msc-top-menu').forEach(menu => {
    const button = menu.querySelector('.msc-menu-open');
    const root = menu.querySelector('.msc-menu-root');
    const inner = menu.closest('.primary-nav');
    const compact = matchMedia(menu.closest('.xe-site-header__nav') ? '(max-width: 1249px)' : '(max-width: 760px)');
    const close = () => {
        menu.querySelectorAll('details[open]').forEach(item => item.open = false);
        button.setAttribute('aria-expanded', 'false');
    };
    function contain(panel) {
        panel.style.left = '';
        if (getComputedStyle(panel).position !== 'absolute') return;
        panel.style.left = '0px';
        const box = panel.getBoundingClientRect();
        const offset = Math.min(0, document.documentElement.clientWidth - box.right - 10);
        panel.style.left = Math.max(10 - box.left, offset) + 'px';
    }
    function layout() {
        // Inner pages already have a toggle for the menu and search field together.
        button.hidden = !!inner || !compact.matches;
        menu.classList.toggle('has-toggle', !button.hidden);
        if (!button.hidden && button.getAttribute('aria-expanded') === 'true') contain(root);
        menu.querySelectorAll('details[open] > ul').forEach(contain);
    }
    button.addEventListener('click', () => {
        const open = button.getAttribute('aria-expanded') !== 'true';
        close();
        if (open) {
            button.setAttribute('aria-expanded', 'true');
            contain(root);
        }
    });
    menu.querySelectorAll('details').forEach(item => {
        item.addEventListener('toggle', () => {
            if (!item.open) return;
            item.parentElement.parentElement.querySelectorAll(':scope > li > details[open]').forEach(other => {
                if (item !== other) other.open = false;
            });
            contain(item.querySelector('ul'));
        });
    });
    document.addEventListener('click', event => {
        if (!menu.contains(event.target) || event.target.closest('a')) close();
    });
    menu.addEventListener('focusout', event => {
        if (event.relatedTarget && !menu.contains(event.relatedTarget)) close();
    });
    menu.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;
        const item = event.target.closest('details[open]');
        if (item) {
            item.open = false;
            item.querySelector('summary').focus();
        } else if (!button.hidden && button.getAttribute('aria-expanded') === 'true') {
            close();
            button.focus();
        } else return;
        event.stopPropagation();
    });
    window.addEventListener('resize', layout);
    layout();
});
