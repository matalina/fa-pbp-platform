<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { listenPrivate } from '@/lib/realtime';

/**
 * "New reply from …" while you read a thread, live. The channel is only
 * open to people who can see the thread; the alert carries no post text.
 */
const props = defineProps<{ threadId: number; shownIds: number[] }>();

const page = usePage<{
    auth: { user: { id: number } | null };
    realtime: { key: string } | null;
}>();

const replies = ref<{ postId: number; by: string }[]>([]);
let stop = (): void => {};

onMounted(() => {
    if (!page.props.auth.user) {
        return;
    }

    stop = listenPrivate<{ postId: number; by: string }>(
        page.props.realtime,
        `forums.thread.${props.threadId}`,
        '.reply.posted',
        (payload) => {
            // Your own reply (already on the page after posting) needs no alert.
            if (
                props.shownIds.includes(payload.postId) ||
                replies.value.some((r) => r.postId === payload.postId)
            ) {
                return;
            }

            replies.value = [...replies.value, payload];
        },
    );
});

onBeforeUnmount(() => stop());
</script>

<template>
    <div role="status" aria-live="polite">
        <p
            v-if="replies.length > 0"
            class="m-0 flex flex-wrap items-center justify-between gap-2 rounded border border-brand bg-surface px-4 py-2"
        >
            <span>
                {{
                    replies.length === 1
                        ? `New reply from ${replies[0].by}.`
                        : `${replies.length} new replies, the latest from ${replies[replies.length - 1].by}.`
                }}
            </span>
            <Link
                :href="`/forums/p/${replies[0].postId}`"
                class="inline-flex min-h-11 items-center font-semibold"
                >Show {{ replies.length === 1 ? 'it' : 'them' }}</Link
            >
        </p>
    </div>
</template>
