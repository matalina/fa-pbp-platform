<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import ChatAvatar from '@/components/chat/ChatAvatar.vue';
import { useDates } from '@/composables/useDates';
import { MoreHorizontal } from '@/lib/icons';
import type { ChatMessage } from '@/types/chat';

/**
 * One chat message: who said it (in their speech colour), when, and the
 * text. Emotes read as "Name does something". The writer can edit their
 * own; moderators hide, restore and delete; anyone can report someone
 * else's.
 */
const props = defineProps<{
    message: ChatMessage;
    highlight: boolean;
    /** The previous message is by the same speaker, close in time. */
    grouped: boolean;
}>();

const emit = defineEmits<{
    edit: [message: ChatMessage, text: string];
    report: [message: ChatMessage];
    hide: [message: ChatMessage];
    restore: [message: ChatMessage];
    remove: [message: ChatMessage];
    history: [message: ChatMessage];
}>();

const { format } = useDates();
const time = computed(() =>
    format(props.message.at, { hour: '2-digit', minute: '2-digit' }),
);
const fullTime = computed(() => format(props.message.at));

const isBot = computed(
    () => props.message.kind === 'bot' || props.message.kind === 'announce',
);
const nameClass = computed(() =>
    props.message.who.kind === 'character' ? 'fa-ct' : 'text-ink',
);

const menuItem =
    'flex min-h-11 w-full items-center rounded px-3 text-left text-sm text-ink hover:bg-chip';

const menuOpen = ref(false);
const editing = ref(false);
const draft = ref('');
const editor = ref<HTMLTextAreaElement | null>(null);

const hasActions = computed(
    () =>
        (props.message.mine && !props.message.hidden) ||
        props.message.canReport ||
        props.message.canModerate,
);

async function startEdit(): Promise<void> {
    menuOpen.value = false;
    draft.value = props.message.source ?? '';
    editing.value = true;
    await nextTick();
    editor.value?.focus();
}

function saveEdit(): void {
    const text = draft.value.trim();

    if (text !== '' && text !== props.message.source) {
        emit('edit', props.message, text);
    }

    editing.value = false;
}

function editKeydown(event: KeyboardEvent): void {
    if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();
        saveEdit();
    } else if (event.key === 'Escape') {
        editing.value = false;
    }
}

function act(
    action: 'report' | 'hide' | 'restore' | 'remove' | 'history',
): void {
    menuOpen.value = false;
    // Each event carries the message; the room does the work.
    switch (action) {
        case 'report':
            emit('report', props.message);
            break;
        case 'hide':
            emit('hide', props.message);
            break;
        case 'restore':
            emit('restore', props.message);
            break;
        case 'remove':
            emit('remove', props.message);
            break;
        case 'history':
            emit('history', props.message);
            break;
    }
}
</script>

<template>
    <article
        :id="`chat-m${message.id}`"
        class="group relative flex gap-3 rounded px-2"
        :class="[
            grouped ? 'py-0.5' : 'pt-2 pb-0.5',
            highlight ? 'bg-chip' : '',
            message.hidden ? 'opacity-60' : '',
        ]"
        :aria-label="`${message.who.name}, ${fullTime}`"
    >
        <div class="w-10 flex-none">
            <ChatAvatar v-if="!grouped" :who="message.who" />
            <span
                v-else
                class="block pt-1 font-mono text-[11px] text-subtle opacity-0 group-focus-within:opacity-100 group-hover:opacity-100"
                aria-hidden="true"
                >{{ time }}</span
            >
        </div>

        <div class="min-w-0 flex-1">
            <div
                v-if="!grouped"
                class="flex flex-wrap items-baseline gap-x-2 gap-y-0.5"
            >
                <component
                    :is="message.who.url ? 'a' : 'span'"
                    :href="message.who.url ?? undefined"
                    class="font-bold no-underline"
                    :class="nameClass"
                    :style="message.who.style"
                    >{{ message.who.name }}</component
                >
                <span
                    v-if="message.who.kind === 'account'"
                    class="rounded-sm border border-line px-1.5 text-[11px] font-bold tracking-[0.06em] text-subtle uppercase"
                    >Account</span
                >
                <span
                    v-else-if="isBot"
                    class="rounded-sm border border-line px-1.5 text-[11px] font-bold tracking-[0.06em] text-subtle uppercase"
                    >Bot</span
                >
                <time
                    :datetime="message.at ?? undefined"
                    :title="fullTime"
                    class="font-mono text-xs text-subtle"
                    >{{ time }}</time
                >
                <span v-if="message.edited" class="text-xs text-subtle"
                    >(edited)</span
                >
                <span
                    v-if="message.hidden"
                    class="rounded-sm bg-amber-bg px-1.5 text-xs font-semibold text-amber-ink"
                    >Hidden</span
                >
            </div>

            <form v-if="editing" class="mt-1" @submit.prevent="saveEdit">
                <label :for="`chat-edit-${message.id}`" class="sr-only"
                    >Edit your message</label
                >
                <textarea
                    :id="`chat-edit-${message.id}`"
                    ref="editor"
                    v-model="draft"
                    rows="2"
                    maxlength="2000"
                    class="w-full resize-y rounded border border-line bg-ground p-2 text-[15px] text-ink"
                    @keydown="editKeydown"
                />
                <div class="mt-1 flex gap-3 text-sm">
                    <button
                        type="submit"
                        class="min-h-11 font-semibold text-link"
                    >
                        Save
                    </button>
                    <button
                        type="button"
                        class="min-h-11 text-subtle"
                        @click="editing = false"
                    >
                        Cancel
                    </button>
                    <span class="self-center text-xs text-subtle"
                        >Enter saves, Esc cancels</span
                    >
                </div>
            </form>
            <div
                v-else
                class="text-[15px] leading-relaxed break-words [&_p]:m-0"
                :class="message.kind === 'emote' ? 'italic [&_p]:inline' : ''"
            >
                <span
                    v-if="message.kind === 'emote'"
                    :class="nameClass"
                    :style="message.who.style"
                    >{{ message.who.name }}
                </span>
                <!-- eslint-disable-next-line vue/no-v-html -- s9e output, escaped and cleaned on the server -->
                <span v-html="message.html" />
            </div>
        </div>

        <div
            v-if="hasActions && !editing"
            class="absolute top-1 right-1 opacity-0 group-focus-within:opacity-100 group-hover:opacity-100"
            :class="menuOpen ? 'opacity-100' : ''"
        >
            <button
                type="button"
                class="flex h-9 w-9 items-center justify-center rounded border border-line bg-surface text-subtle hover:text-ink"
                :aria-label="`Actions for this message by ${message.who.name}`"
                :aria-expanded="menuOpen"
                @click="menuOpen = !menuOpen"
            >
                <MoreHorizontal class="h-4 w-4" />
            </button>
            <ul
                v-if="menuOpen"
                class="absolute top-10 right-0 z-30 m-0 w-48 list-none rounded border border-line bg-surface p-1 shadow-lg"
            >
                <li v-if="message.mine && !message.hidden">
                    <button type="button" :class="menuItem" @click="startEdit">
                        Edit
                    </button>
                </li>
                <li v-if="message.canReport && !message.hidden">
                    <button
                        type="button"
                        :class="menuItem"
                        @click="act('report')"
                    >
                        Report
                    </button>
                </li>
                <template v-if="message.canModerate">
                    <li v-if="message.edited">
                        <button
                            type="button"
                            :class="menuItem"
                            @click="act('history')"
                        >
                            Earlier versions
                        </button>
                    </li>
                    <li v-if="!message.hidden">
                        <button
                            type="button"
                            :class="menuItem"
                            @click="act('hide')"
                        >
                            Hide
                        </button>
                    </li>
                    <li v-else>
                        <button
                            type="button"
                            :class="menuItem"
                            @click="act('restore')"
                        >
                            Restore
                        </button>
                    </li>
                    <li>
                        <button
                            type="button"
                            :class="[menuItem, 'text-destructive']"
                            @click="act('remove')"
                        >
                            Delete for good
                        </button>
                    </li>
                </template>
            </ul>
        </div>
    </article>
</template>
