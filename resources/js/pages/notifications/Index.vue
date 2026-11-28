<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import PageLinks from '@/components/forums/PageLinks.vue';
import PageHead from '@/components/PageHead.vue';
import { useDates } from '@/composables/useDates';
import type { NotificationItem } from '@/types/notifications';

defineProps<{
    items: NotificationItem[];
    unreadOnly: boolean;
    unread: number;
    pagination: { current: number; last: number };
}>();

const { relative, format } = useDates();

function markRead(item: NotificationItem): void {
    router.post(`/notifications/${item.id}/read`, {}, { preserveScroll: true });
}

function markAllRead(): void {
    router.post('/notifications/read', {}, { preserveScroll: true });
}
</script>

<template>
    <PageHead
        title="Notifications"
        description="Replies, mentions, quotes and news about your account."
    />

    <div class="flex flex-col gap-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1
                    class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]"
                >
                    Notifications
                </h1>
                <p class="mt-2 text-subtle">
                    {{
                        unread === 0
                            ? 'You’re all caught up.'
                            : `${unread} unread`
                    }}
                    ·
                    <Link href="/settings/notifications"
                        >Choose what you’re told about</Link
                    >
                </p>
            </div>
            <button
                v-if="unread > 0"
                type="button"
                class="min-h-11 rounded border border-line bg-surface px-4 font-semibold text-ink hover:bg-chip"
                @click="markAllRead"
            >
                Mark all read
            </button>
        </div>

        <nav aria-label="Show" class="flex gap-1">
            <Link
                href="/notifications"
                class="inline-flex min-h-11 items-center rounded px-3 font-semibold no-underline"
                :class="!unreadOnly ? 'bg-chip text-ink' : 'text-link'"
                :aria-current="!unreadOnly ? 'page' : undefined"
                >All</Link
            >
            <Link
                href="/notifications?unread=1"
                class="inline-flex min-h-11 items-center rounded px-3 font-semibold no-underline"
                :class="unreadOnly ? 'bg-chip text-ink' : 'text-link'"
                :aria-current="unreadOnly ? 'page' : undefined"
                >Unread</Link
            >
        </nav>

        <p
            v-if="items.length === 0"
            class="m-0 rounded border border-line bg-surface p-5"
        >
            {{
                unreadOnly
                    ? 'No unread notifications.'
                    : 'Nothing yet. Replies in threads you’re subscribed to, @mentions and quotes of your posts show up here.'
            }}
        </p>

        <ul
            v-else
            class="m-0 flex list-none flex-col rounded border border-line bg-surface p-0"
        >
            <li
                v-for="item in items"
                :key="item.id"
                class="flex items-start gap-3 border-b border-line px-4 py-3 last:border-b-0 sm:px-5"
            >
                <span
                    class="mt-2 size-2 flex-none rounded-full"
                    :class="item.unread ? 'bg-brand' : 'bg-transparent'"
                    aria-hidden="true"
                />
                <div class="min-w-0 flex-1">
                    <Link
                        :href="item.url"
                        class="text-[17px] text-ink no-underline hover:text-link"
                        :class="item.unread ? 'font-semibold' : ''"
                    >
                        {{ item.text }}
                        <span v-if="item.unread" class="sr-only">
                            (unread)</span
                        >
                    </Link>
                    <p
                        v-if="item.detail"
                        class="m-0 mt-1 text-sm whitespace-pre-line text-subtle"
                    >
                        {{ item.detail }}
                    </p>
                    <p class="m-0 mt-1 font-mono text-xs text-subtle">
                        <time
                            :datetime="item.at ?? undefined"
                            :title="format(item.at)"
                            >{{ relative(item.at) }}</time
                        >
                    </p>
                </div>
                <button
                    v-if="item.unread"
                    type="button"
                    class="min-h-11 flex-none rounded px-2 text-sm font-semibold text-link hover:bg-chip"
                    @click="markRead(item)"
                >
                    Mark read
                </button>
            </li>
        </ul>

        <PageLinks
            v-if="pagination.last > 1"
            :pagination="{ ...pagination, total: 0 }"
            label="Notification pages"
        />
    </div>
</template>
