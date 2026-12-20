// Keep the image link and its accessible name if a remote product photo fails.
document.querySelectorAll('.msc-shopping-image img').forEach(image => {
    const update = () => image.toggleAttribute('data-unavailable', !image.naturalWidth);
    image.addEventListener('error', update);
    image.addEventListener('load', update);
    if (image.complete) update();
});
