// Instantiate a desktop tag at most once, including when the window grows after load.
document.querySelectorAll('template[data-placement-code]').forEach(template => {
    const slot = template.parentElement;
    const observer = new ResizeObserver(() => {
        if (!slot.getClientRects().length) return;
        observer.disconnect();
        template.replaceWith(document.importNode(template.content, true));
    });
    observer.observe(slot);
});
