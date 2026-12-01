import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

/**
 * Inertia lists arrive with their data, so "loading" is the in-flight
 * search, filter or page request, not the first render.
 *
 * Partial reloads (a poll that sets `only`) are ignored. Those are not
 * a search, a filter or a change of page.
 */
function hrefOf(url) {
    if (!url) {
        return '';
    }

    if (typeof url === 'string') {
        return url;
    }

    if (typeof url.href === 'string') {
        return url.href;
    }

    return String(url);
}

function pathnameOf(url) {
    const href = hrefOf(url);

    try {
        return new URL(href, window.location.origin).pathname;
    } catch {
        return href.split('?')[0];
    }
}

function isListVisit(visit) {
    if (!visit || visit.prefetch) {
        return false;
    }

    const method = String(visit.method || 'get').toLowerCase();

    if (method !== 'get') {
        return false;
    }

    if (pathnameOf(visit.url) !== window.location.pathname) {
        return false;
    }

    if (Array.isArray(visit.only) && visit.only.length > 0) {
        return false;
    }

    return true;
}

export function useListState(rowCount) {
    const [phase, setPhase] = useState('idle');
    const flight = useRef(null);
    const pageUrl = usePage().url;

    useEffect(() => {
        const offStart = router.on('start', (event) => {
            const visit = event.detail?.visit;

            if (!isListVisit(visit)) {
                return;
            }

            flight.current = { visit, failed: false };
            setPhase('loading');
        });

        const markFailed = () => {
            if (flight.current) {
                flight.current.failed = true;
            }
        };

        const offException = router.on('exception', markFailed);
        const offInvalid = router.on('invalid', markFailed);

        const offFinish = router.on('finish', (event) => {
            const current = flight.current;
            const finished = event.detail?.visit;

            if (!current || !isListVisit(finished)) {
                return;
            }

            if (hrefOf(finished.url) !== hrefOf(current.visit.url)) {
                return;
            }

            setPhase(current.failed ? 'error' : 'idle');
        });

        return () => {
            offStart();
            offException();
            offInvalid();
            offFinish();
        };
    }, [pageUrl]);

    const retry = () => {
        const visit = flight.current?.visit;

        if (!visit) {
            return;
        }

        router.visit(hrefOf(visit.url), {
            method: visit.method,
            data: visit.data,
            preserveState: visit.preserveState,
            preserveScroll: visit.preserveScroll,
            replace: visit.replace,
            only: visit.only,
        });
    };

    let status = 'ready';

    if (phase === 'loading') {
        status = 'loading';
    } else if (phase === 'error') {
        status = 'error';
    } else if (rowCount === 0) {
        status = 'empty';
    }

    return { status, retry };
}
