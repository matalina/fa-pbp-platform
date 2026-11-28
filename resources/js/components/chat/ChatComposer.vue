<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import MentionList from '@/components/editor/MentionList.vue';
import { useMentions } from '@/composables/useMentions';
import { Bold, Italic } from '@/lib/icons';
import type { SpeakAsOption } from '@/types/chat';

/**
 * The message box: who to speak as, a few formatting buttons (bold,
 * italic and the character tags), @mention suggestions, Enter to send
 * and Shift+Enter for a new line.
 */
const props = defineProps<{
    options: SpeakAsOption[];
    isIc: boolean;
    maxLength: number;
    busy: boolean;
    error: string | null;
}>();

const as = defineModel<string>('as', { required: true });

const emit = defineEmits<{ send: [text: string]; typing: [] }>();

const text = ref('');
const field = ref<HTMLTextAreaElement | null>(null);
const mentions = useMentions(field, text, 'chat-message');

const speaker = computed(
    () => props.options.find((o) => o.value === as.value)?.label ?? '',
);
const placeholder = computed(() =>
    props.isIc && speaker.value
        ? `Write as ${speaker.value}. BBCode and Markdown both work.`
        : 'Write a message. BBCode and Markdown both work.',
);

const tags = ['speech', 'text', 'letter', 'scroll'] as const;
const tagLabels: Record<(typeof tags)[number], string> = {
    speech: 'Speech in your colour',
    text: 'Text message (monospaced)',
    letter: 'Letter (handwritten)',
    scroll: 'The Scroll (terminal)',
};

async function wrap(open: string, close: string): Promise<void> {
    const el = field.value;

    if (!el) {
        return;
    }

    const start = el.selectionStart ?? text.value.length;
    const end = el.selectionEnd ?? start;
    text.value =
        text.value.slice(0, start) +
        open +
        text.value.slice(start, end) +
        close +
        text.value.slice(end);

    await nextTick();
    el.focus();
    el.setSelectionRange(start + open.length, end + open.length);
}

function send(): void {
    const value = text.value.trim();

    if (value === '' || props.busy) {
        return;
    }

    emit('send', value);
}

let lastTyping = 0;

function keydown(event: KeyboardEvent): void {
    mentions.keydown(event);

    if (event.defaultPrevented) {
        return;
    }

    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
        event.preventDefault();
        send();

        return;
    }

    // At most one "is typing" every few seconds.
    if (Date.now() - lastTyping > 3000) {
        lastTyping = Date.now();
        emit('typing');
    }
}

/** Called by the room once the message is saved. */
function clear(): void {
    text.value = '';
    mentions.close();
    void nextTick(() => field.value?.focus());
}

watch(
    () => props.error,
    () => field.value?.focus(),
);

defineExpose({ clear });
</script>

<template>
    <section
        aria-label="Send a message"
        class="flex flex-col gap-2 border-t border-line bg-surface px-3 py-3 sm:px-6"
    >
        <div class="flex flex-wrap items-center gap-2">
            <label for="chat-as" class="text-sm font-semibold text-subtle"
                >Speak as</label
            >
            <select
                id="chat-as"
                v-model="as"
                class="min-h-10 max-w-[60vw] min-w-0 rounded border border-line bg-ground px-2 text-sm font-medium text-ink sm:min-w-56"
            >
                <option v-for="o in options" :key="o.value" :value="o.value">
                    {{ o.label }}
                </option>
            </select>
            <span v-if="isIc" class="hidden text-sm text-subtle md:inline"
                >IC channels allow characters only</span
            >
            <div
                role="toolbar"
                aria-label="Formatting"
                class="ml-auto flex flex-wrap gap-1"
            >
                <button
                    type="button"
                    aria-label="Bold"
                    class="flex h-9 w-9 items-center justify-center rounded text-ink hover:bg-chip"
                    @click="wrap('[b]', '[/b]')"
                >
                    <Bold class="h-3.5 w-3.5" />
                </button>
                <button
                    type="button"
                    aria-label="Italic"
                    class="flex h-9 w-9 items-center justify-center rounded text-ink hover:bg-chip"
                    @click="wrap('[i]', '[/i]')"
                >
                    <Italic class="h-3.5 w-3.5" />
                </button>
                <button
                    v-for="tag in tags"
                    :key="tag"
                    type="button"
                    :title="tagLabels[tag]"
                    class="h-9 rounded border border-line bg-ground px-2 font-mono text-[13px] text-ink hover:bg-chip"
                    @click="wrap(`[${tag}]`, `[/${tag}]`)"
                >
                    [{{ tag }}]
                </button>
            </div>
        </div>
        <div class="flex gap-2">
            <div class="relative min-w-0 flex-1">
                <label for="chat-message" class="sr-only">Message</label>
                <textarea
                    id="chat-message"
                    ref="field"
                    v-model="text"
                    rows="2"
                    :maxlength="maxLength"
                    :placeholder="placeholder"
                    class="block w-full resize-none rounded border border-line bg-ground px-3 py-2 text-[15px] leading-normal text-ink"
                    v-bind="mentions.inputAttrs.value"
                    @input="mentions.update"
                    @click="mentions.update"
                    @keydown="keydown"
                    @blur="mentions.close"
                />
                <!-- Suggestions open above the box, which sits at the bottom of the window. -->
                <div
                    class="absolute inset-x-0 bottom-full mb-1 [&_ul]:top-auto [&_ul]:bottom-0"
                >
                    <MentionList :mentions="mentions" />
                </div>
            </div>
            <button
                type="button"
                class="min-w-24 rounded bg-action px-4 font-semibold text-white disabled:opacity-60"
                :disabled="busy || text.trim() === ''"
                @click="send"
            >
                Send
            </button>
        </div>
        <p v-if="error" class="m-0 text-sm text-destructive" role="alert">
            {{ error }}
        </p>
    </section>
</template>
