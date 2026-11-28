<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { listenPrivate } from '@/lib/realtime';

/**
 * "New message from …" while you read a conversation, live. The channel
 * is open only to the conversation's participants and carries no text.
 */
const props = defineProps<{ conversationId: number; shownIds: number[] }>();

const page = usePage<{
    auth: { user: { id: number } | null };
    realtime: { key: string } | null;
}>();

const arrived = ref<{ messageId: number; by: string }[]>([]);
let stop = (): void => {};

onMounted(() => {
    if (!page.props.auth.user) {
        return;
    }

    stop = listenPrivate<{ messageId: number; by: string }>(
        page.props.realtime,
        `messages.conversation.${props.conversationId}`,
        '.message.posted',
        (payload) => {
            if (
                props.shownIds.includes(payload.messageId) ||
                arrived.value.some((m) => m.messageId === payload.messageId)
            ) {
                return;
            }

            arrived.value = [...arrived.value, payload];
        },
    );
});

onBeforeUnmount(() => stop());
</script>

<template>
    <div role="status" aria-live="polite">
        <p
            v-if="arrived.length > 0"
            class="m-0 flex flex-wrap items-center justify-between gap-2 rounded border border-brand bg-surface px-4 py-2"
        >
            <span>
                {{
                    arrived.length === 1
                        ? `New message from ${arrived[0].by}.`
                        : `${arrived.length} new messages, the latest from ${arrived[arrived.length - 1].by}.`
                }}
            </span>
            <Link
                :href="`/messages/m/${arrived[0].messageId}`"
                class="inline-flex min-h-11 items-center font-semibold"
                >Show {{ arrived.length === 1 ? 'it' : 'them' }}</Link
            >
        </p>
    </div>
</template>
