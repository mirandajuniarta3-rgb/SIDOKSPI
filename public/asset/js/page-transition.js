
(() => {
    'use strict';

    const TRANSITION_DURATION = 180;
    let isNavigating = false;

    const isModifiedClick = (event) => {
        return (
            event.button !== 0 ||
            event.ctrlKey ||
            event.shiftKey ||
            event.altKey ||
            event.metaKey
        );
    };

    const shouldSkipTransition = (link, event, url) => {
        if (!link || !url) return true;

        if (event.defaultPrevented || isModifiedClick(event)) {
            return true;
        }

        if (
            link.target === '_blank' ||
            link.hasAttribute('download') ||
            link.hasAttribute('data-no-transition') ||
            link.getAttribute('rel')?.includes('external')
        ) {
            return true;
        }

        if (!['http:', 'https:'].includes(url.protocol)) {
            return true;
        }

        if (url.origin !== window.location.origin) {
            return true;
        }

        const currentUrl = new URL(window.location.href);

        if (
            url.pathname === currentUrl.pathname &&
            url.search === currentUrl.search &&
            url.hash !== currentUrl.hash
        ) {
            return true;
        }

        if (url.href === currentUrl.href) {
            return true;
        }

        return false;
    };

    document.addEventListener('click', (event) => {
        const link = event.target.closest('a[href]');

        if (!link || isNavigating) return;

        let url;

        try {
            url = new URL(link.href, window.location.href);
        } catch {
            return;
        }

        if (shouldSkipTransition(link, event, url)) {
            return;
        }

        event.preventDefault();

        isNavigating = true;

        document.body.classList.add('page-leaving');

        window.setTimeout(() => {
            window.location.assign(url.href);
        }, TRANSITION_DURATION);
    }, true);

    window.addEventListener('pageshow', () => {
        isNavigating = false;
        document.body.classList.remove('page-leaving');
    });

    window.addEventListener('pagehide', () => {
        document.body.classList.remove('page-leaving');
    });
})();
