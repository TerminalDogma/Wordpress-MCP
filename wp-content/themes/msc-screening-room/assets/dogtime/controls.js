document.querySelectorAll('[data-dogtime-menu]').forEach((button) => {
    button.addEventListener('click', () => {
        button.setAttribute('aria-expanded', String(button.getAttribute('aria-expanded') === 'false'));
    });
});

const searchToggle = document.querySelector('[data-dogtime-search]');
const searchPanel = document.getElementById('dogtime-search-form');

if (searchToggle && searchPanel) {
    function showSearch(open) {
        searchPanel.classList.toggle('opened', open);
        searchToggle.setAttribute('aria-expanded', String(open));
        (open ? searchPanel.querySelector('input') : searchToggle).focus();
    }

    searchToggle.addEventListener('click', () => showSearch(true));
    searchPanel.querySelector('[data-dogtime-close]').addEventListener('click', () => showSearch(false));
    searchPanel.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') showSearch(false);
    });
}

document.querySelectorAll('.is-layout-carousel.dogtime-collection').forEach((carousel) => {
    const list = carousel.querySelector('.wp-block-xwp-curated-content__cards');
    const buttons = carousel.querySelectorAll('[data-dogtime-scroll]');
    function updateButtons() {
        const end = list.scrollWidth - list.clientWidth;
        buttons[0].disabled = list.scrollLeft < 2;
        buttons[1].disabled = list.scrollLeft >= end - 2;
    }

    buttons.forEach((button) => {
        button.addEventListener('click', () => {
            const behavior = matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
            list.scrollBy({ left: list.clientWidth * Number(button.dataset.dogtimeScroll), behavior });
        });
    });
    list.addEventListener('scroll', updateButtons, { passive: true });
    new ResizeObserver(updateButtons).observe(list);
    updateButtons();
});

const moreBreeds = document.querySelector('[data-dogtime-more]');
if (moreBreeds) {
    moreBreeds.addEventListener('click', async (event) => {
        const link = event.target.closest('a');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

        event.preventDefault();
        if (moreBreeds.getAttribute('aria-busy') === 'true') return;
        moreBreeds.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(link.href);
            if (!response.ok) throw new Error('Could not load breeds');
            const nextPage = new DOMParser().parseFromString(await response.text(), 'text/html');
            const cards = nextPage.querySelector('#dogtime-directory-cards');
            if (!cards) throw new Error('Missing breed results');
            const firstLink = cards.querySelector('a[tabindex]:not([tabindex="-1"]), a:not([tabindex])');
            document.getElementById('dogtime-directory-cards').append(...cards.children);

            const creditList = document.querySelector('#msc-source-footer ul');
            if (creditList) {
                const creditedUrls = new Set([...creditList.querySelectorAll('.msc-source a:first-child')].map((source) => source.href));
                for (const credit of nextPage.querySelectorAll('#msc-source-footer li')) {
                    const url = credit.querySelector('.msc-source a')?.href;
                    if (url && !creditedUrls.has(url)) {
                        creditList.append(credit);
                        creditedUrls.add(url);
                    }
                }
            }

            const nextLink = nextPage.querySelector('[data-dogtime-more] a');
            if (nextLink) {
                link.href = nextLink.href;
            } else {
                link.remove();
            }
            if (firstLink) firstLink.focus({ preventScroll: true });
        } catch {
            location.assign(link.href);
        } finally {
            moreBreeds.removeAttribute('aria-busy');
        }
    });
}
