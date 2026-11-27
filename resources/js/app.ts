import { config as fontAwesomeConfig } from '@fortawesome/fontawesome-svg-core';
import { createInertiaApp } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import { pageLayout, pageTitle, setUpApp } from '@/lib/appOptions';
import { initializeFlashToast } from '@/lib/flashToast';
import { initializeVideos } from '@/lib/videos';

// Font Awesome's CSS is imported in app.css instead, inside a layer.
fontAwesomeConfig.autoAddCss = false;

// The server renders each first page (ssr.ts); this takes it over.
void createInertiaApp({
    title: pageTitle,
    layout: pageLayout,
    withApp: setUpApp,
    progress: {
        color: '#E53E09',
    },
});

// Keeps light / dark mode in step with the server...
initializeTheme();

// YouTube videos in posts load only when the reader selects play.
initializeVideos();

// This will listen for flash toast data from the server...
initializeFlashToast();
