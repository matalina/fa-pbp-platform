import { config as fontAwesomeConfig } from '@fortawesome/fontawesome-svg-core';
import { createInertiaApp } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';
import { initializeVideos } from '@/lib/videos';

// Font Awesome's CSS is imported in app.css instead, inside a layer.
fontAwesomeConfig.autoAddCss = false;

const appName = import.meta.env.VITE_APP_NAME || 'The First Age';

void createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    withApp: (app) => {
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#E53E09',
    },
});

// Keeps light / dark mode in step with the server...
initializeTheme();

/// YouTube videos in posts load only when the reader selects play.
initializeVideos();

// This will listen for flash toast data from the server...
initializeFlashToast();
