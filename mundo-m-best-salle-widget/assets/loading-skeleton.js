(() => {
    'use strict';

    const pendingImages = new WeakSet();

    function watchImage(image) {
        if (pendingImages.has(image) || image.complete || !image.isConnected) return;
        pendingImages.add(image);

        // The image retains its native dimensions: skeletons must not move content.
        image.classList.add('mm-image-loading');
        const done = () => image.classList.remove('mm-image-loading');
        image.addEventListener('load', done, { once: true });
        image.addEventListener('error', done, { once: true });
        if (image.complete) done();
    }

    function watchImages(root) {
        if (root.nodeType !== Node.ELEMENT_NODE) return;
        if (root.matches('img')) watchImage(root);
        root.querySelectorAll('img').forEach(watchImage);
    }

    function init() {
        watchImages(document.body);
        const observer = new MutationObserver(records => {
            records.forEach(record => record.addedNodes.forEach(watchImages));
        });
        observer.observe(document.body, { childList: true, subtree: true });

    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true });
    else init();
})();
