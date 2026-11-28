import type { App, Component } from 'vue';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import ChatLayout from '@/layouts/ChatLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import StaffLayout from '@/layouts/StaffLayout.vue';

/**
 * What the browser app (app.ts) and the server renderer (ssr.ts) share,
 * so both build the same page.
 */
const appName = import.meta.env.VITE_APP_NAME || 'The First Age';

export function pageTitle(title: string): string {
    return title ? `${title} · ${appName}` : appName;
}

export function pageLayout(name: string): Component | Component[] {
    switch (true) {
        case name.startsWith('auth/'):
            return AuthLayout;
        // Chat fills the window under the header.
        case name.startsWith('chat/'):
            return ChatLayout;
        case name.startsWith('settings/'):
            return [AppLayout, SettingsLayout];
        // The staff area: approvals, moderation and site tools, with a sidebar.
        case name.startsWith('staff/') ||
            name.startsWith('admin/') ||
            name.startsWith('moderation/'):
            return [AppLayout, StaffLayout];
        default:
            return AppLayout;
    }
}

export function setUpApp(app: App): void {
    app.directive('focus', {
        mounted: (el: HTMLElement, shouldFocus) => {
            if (shouldFocus.value !== false) {
                el.focus();
            }
        },
    });
}
