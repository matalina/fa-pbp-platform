<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import { useDates } from '@/composables/useDates';
import { requestJson } from '@/lib/http';
import { Bell } from '@/lib/icons';
import { listenPrivate, NOTIFICATIONS_CHANGED } from '@/lib/realtime';
import type { NotificationItem } from '@/types/notifications';

const page = usePage<{
    auth: { user: { id: number } | null };
    notifications: { unread: number } | null;
    realtime: { key: string } | null;
}>();
const { relative } = useDates();

const unread = ref(page.props.notifications?.unread ?? 0);
watch(
    () => page.props.notifications?.unread,
    (value) => {
        if (value !== undefined) {
            unread.value = value;
        }
    },
);

const open = ref(false);
const loading = ref(false);
const failed = ref(false);
const items = ref<NotificationItem[]>([]);
const root = ref<HTMLElement | null>(null);
const button = ref<HTMLButtonElement | null>(null);
const panel = ref<HTMLElement | null>(null);
const announcement = ref('');

const label = computed(() =>
    unread.value === 0
        ? 'Notifications, none unread'
        : `Notifications, ${unread.value} unread`,
);
const badge = computed(() =>
    unread.value > 99 ? '99+' : String(unread.value),
);

async function load(): Promise<void> {
    loading.value = true;
    failed.value = false;

    try {
        const data = await requestJson<{
            items: NotificationItem[];
            unread: number;
        }>('GET', '/notifications/recent');
        items.value = data.items;
        unread.value = data.unread;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}

async function toggle(): Promise<void> {
    open.value = !open.value;

    if (open.value) {
        await load();
        await nextTick();
        panel.value?.querySelector<HTMLElement>('a, button')?.focus();
    }
}

function close(returnFocus = false): void {
    open.value = false;

    if (returnFocus) {
        button.value?.focus();
    }
}

async function markRead(item: NotificationItem): Promise<void> {
    const data = await requestJson<{ unread: number }>(
        'POST',
        `/notifications/${item.id}/read`,
        {},
    );
    item.unread = false;
    unread.value = data.unread;
}

async function markAllRead(): Promise<void> {
    await requestJson('POST', '/notifications/read', {});
    items.value.forEach((item) => (item.unread = false));
    unread.value = 0;
}

function onDocumentClick(event: MouseEvent): void {
    if (open.value && !root.value?.contains(event.target as Node)) {
        close();
    }
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && open.value) {
        close(true);
    }
}

let stopListening = (): void => {};
let stopNavigate = (): void => {};

onMounted(() => {
    document.addEventListener('click', onDocumentClick);

    const user = page.props.auth.user;

    if (user) {
        stopListening = listenPrivate<{ unread: number }>(
            page.props.realtime,
            `App.Models.User.${user.id}`,
            NOTIFICATIONS_CHANGED,
            (payload) => {
                if (payload.unread > unread.value) {
                    announcement.value = 'You have a new notification.';
                }

                unread.value = payload.unread;

                if (open.value) {
                    void load();
                }
            },
        );
    }

    stopNavigate = router.on('navigate', () => close());
});

onBeforeUnmount(() => {
    document.removeEventListener('click', onDocumentClick);
    stopListening();
    stopNavigate();
});
</script>

<template>
    <div ref="root" class="relative flex-none" @keydown="onKeydown">
        <button
            ref="button"
            type="button"
            class="relative flex size-11 items-center justify-center rounded border border-line bg-transparent text-ink hover:bg-chip"
            :aria-label="label"
            :title="label"
            :aria-expanded="open"
            aria-controls="notification-panel"
            data-test="notification-bell"
            @click="toggle"
        >
            <Bell class="size-[18px]" />
            <span
                v-if="unread > 0"
                class="absolute -top-1.5 -right-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-brand px-1 text-[11px] leading-none font-bold text-white"
                aria-hidden="true"
                data-test="notification-count"
                >{{ badge }}</span
            >
        </button>
        <span class="sr-only" role="status" aria-live="polite">{{
            announcement
        }}</span>

        <section
            v-if="open"
            id="notification-panel"
            ref="panel"
            aria-label="Notifications"
            class="fixed inset-x-2 top-[4.5rem] z-50 max-h-[75svh] overflow-y-auto rounded border border-line bg-surface text-ink shadow-lg sm:absolute sm:inset-x-auto sm:top-full sm:right-0 sm:mt-2 sm:w-96"
        >
            <div
                class="flex items-center justify-between gap-2 border-b border-line px-4 py-2"
            >
                <h2
                    class="m-0 font-display text-base font-semibold tracking-[0.08em] uppercase"
                >
                    Notifications
                </h2>
                <button
                    v-if="unread > 0"
                    type="button"
                    class="min-h-11 rounded px-2 text-sm font-semibold text-link hover:bg-chip"
                    @click="markAllRead"
                >
                    Mark all read
                </button>
            </div>

            <p
                v-if="loading && items.length === 0"
                class="px-4 py-6 text-sm text-subtle"
            >
                Loading…
            </p>
            <p v-else-if="failed" class="px-4 py-6 text-sm text-subtle">
                Notifications couldn’t be loaded. Try again in a moment.
            </p>
            <p
                v-else-if="items.length === 0"
                class="px-4 py-6 text-sm text-subtle"
            >
                Nothing yet. Replies in threads you follow, mentions and quotes
                show up here.
            </p>

            <ul v-else class="m-0 list-none p-0">
                <li
                    v-for="item in items"
                    :key="item.id"
                    class="flex items-start gap-2 border-b border-line px-4 py-2 last:border-b-0"
                    :class="item.unread ? 'bg-chip/40' : ''"
                >
                    <span
                        class="mt-2 size-2 flex-none rounded-full"
                        :class="item.unread ? 'bg-brand' : 'bg-transparent'"
                        aria-hidden="true"
                    />
                    <div class="min-w-0 flex-1">
                        <Link
                            :href="item.url"
                            class="block py-1 text-sm text-ink no-underline hover:text-link"
                            :class="item.unread ? 'font-semibold' : ''"
                        >
                            {{ item.text }}
                            <span v-if="item.unread" class="sr-only">
                                (unread)</span
                            >
                        </Link>
                        <p
                            v-if="item.detail"
                            class="m-0 line-clamp-2 text-sm text-subtle"
                        >
                            {{ item.detail }}
                        </p>
                        <p class="m-0 font-mono text-xs text-subtle">
                            {{ relative(item.at) }}
                        </p>
                    </div>
                    <button
                        v-if="item.unread"
                        type="button"
                        class="min-h-11 flex-none rounded px-2 text-xs font-semibold text-link hover:bg-chip"
                        @click="markRead(item)"
                    >
                        Mark read
                    </button>
                </li>
            </ul>

            <div class="border-t border-line px-4 py-2 text-sm">
                <Link
                    href="/notifications"
                    class="inline-flex min-h-11 items-center font-semibold"
                    >See all notifications</Link
                >
                <span class="text-subtle"> · </span>
                <Link
                    href="/settings/notifications"
                    class="inline-flex min-h-11 items-center font-semibold"
                    >Settings</Link
                >
            </div>
        </section>
    </div>
</template>
