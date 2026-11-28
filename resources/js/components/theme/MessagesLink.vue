<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Envelope } from '@/lib/icons';
import { MESSAGES_CHANGED } from '@/lib/messages';
import { listenPrivate } from '@/lib/realtime';

/**
 * The header's link to private messages, with the number of conversations
 * holding unread messages (muted ones aside), updating live.
 */
const page = usePage<{
    auth: { user: { id: number } | null };
    messages: { unread: number } | null;
    realtime: { key: string } | null;
}>();

const unread = ref(page.props.messages?.unread ?? 0);
watch(
    () => page.props.messages?.unread,
    (value) => {
        if (value !== undefined) {
            unread.value = value;
        }
    },
);

const label = computed(() =>
    unread.value === 0
        ? 'Messages, none unread'
        : `Messages, ${unread.value} ${unread.value === 1 ? 'conversation' : 'conversations'} unread`,
);
const badge = computed(() =>
    unread.value > 99 ? '99+' : String(unread.value),
);
const announcement = ref('');

let stop = (): void => {};

onMounted(() => {
    const user = page.props.auth.user;

    if (user) {
        stop = listenPrivate<{ unread: number }>(
            page.props.realtime,
            `App.Models.User.${user.id}`,
            MESSAGES_CHANGED,
            (payload) => {
                if (payload.unread > unread.value) {
                    announcement.value = 'You have a new private message.';
                }

                unread.value = payload.unread;
            },
        );
    }
});

onBeforeUnmount(() => stop());
</script>

<template>
    <div class="relative flex-none">
        <Link
            href="/messages"
            class="relative flex size-11 items-center justify-center rounded border border-line bg-transparent text-ink hover:bg-chip"
            :aria-label="label"
            :title="label"
            data-test="messages-link"
        >
            <Envelope class="size-[18px]" />
            <span
                v-if="unread > 0"
                class="absolute -top-1.5 -right-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-brand px-1 text-[11px] leading-none font-bold text-white"
                aria-hidden="true"
                data-test="messages-count"
                >{{ badge }}</span
            >
        </Link>
        <span class="sr-only" role="status" aria-live="polite">{{
            announcement
        }}</span>
    </div>
</template>
