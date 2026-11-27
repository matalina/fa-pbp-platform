import { config as fontAwesomeConfig } from '@fortawesome/fontawesome-svg-core';
import { createInertiaApp } from '@inertiajs/vue3';
import { pageLayout, pageTitle, setUpApp } from '@/lib/appOptions';

/**
 * The server renderer: every first page arrives as full HTML, so search
 * engines see it and nothing flashes. @inertiajs/vite wraps this in the
 * SSR server (php artisan inertia:start-ssr runs it). Nothing here may
 * touch window or document: they don't exist on the server.
 */
fontAwesomeConfig.autoAddCss = false;

void createInertiaApp({
    title: pageTitle,
    layout: pageLayout,
    withApp: setUpApp,
});
