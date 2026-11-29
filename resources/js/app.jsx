import '../css/app.css';
import './bootstrap';

import { createInertiaApp, router } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

// The exported router has no page of its own; Inertia keeps that internally.
// The first paint also skips the navigate event, because the URL has not
// changed, so start from the root element's page and then follow visits.
let currentPage = pageFromDocument();

router.on('beforeUpdate', (event) => {
    currentPage = event.detail.page;
});

router.on('navigate', (event) => {
    currentPage = event.detail.page;
});

createInertiaApp({
    // Read at call time. Client-side navigation replaces the Blade title,
    // and the tenant name lives on the page, not in the Vite env.
    title: (title) => {
        const name = currentPage?.props?.branding?.app_name || appName;

        return title ? `${title} - ${name}` : name;
    },
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.jsx`,
            import.meta.glob('./Pages/**/*.jsx'),
        ),
    setup({ el, App, props }) {
        const root = createRoot(el);

        root.render(<App {...props} />);
    },
    progress: {
        color: '#4B5563',
    },
});

function pageFromDocument() {
    if (typeof document === 'undefined') {
        return null;
    }

    const node = document.getElementById('app');

    if (!node?.dataset.page) {
        return null;
    }

    try {
        return JSON.parse(node.dataset.page);
    } catch {
        return null;
    }
}
