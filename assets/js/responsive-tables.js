/**
 * Fits wide tables into their card.
 * 1. If a table is wider than its .table-responsive wrapper, tighten its cells (.is-tight).
 * 2. If it still does not fit, it scrolls sideways (.is-scrollable) with the Actions column pinned.
 */
(function () {
    'use strict';

    function fit(wrapper) {
        wrapper.classList.remove('is-tight', 'is-scrollable');
        const overflows = () => wrapper.scrollWidth > wrapper.clientWidth + 1;
        if (!overflows()) {
            return;
        }
        wrapper.classList.add('is-tight');
        wrapper.classList.toggle('is-scrollable', overflows());
    }

    document.addEventListener('DOMContentLoaded', function () {
        const widths = new WeakMap();
        const observer = new ResizeObserver(function (entries) {
            entries.forEach(function (entry) {
                // Only width matters; fitting changes the height
                const width = Math.round(entry.contentRect.width);
                if (width && widths.get(entry.target) !== width) {
                    widths.set(entry.target, width);
                    fit(entry.target);
                }
            });
        });

        const wrappers = document.querySelectorAll('.table-responsive');
        wrappers.forEach(function (wrapper) {
            const lastHeading = wrapper.querySelector('thead tr:last-child > th:last-child');
            if (lastHeading && /^actions?$/i.test(lastHeading.textContent.trim())) {
                wrapper.classList.add('has-actions');
            }
            observer.observe(wrapper);
        });

        // Style, corners and density change cell sizes without changing the wrapper width
        new MutationObserver(function () {
            wrappers.forEach(fit);
        }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-ui', 'data-density'] });
        document.fonts.ready.then(function () {
            wrappers.forEach(fit);
        });
    });
})();
