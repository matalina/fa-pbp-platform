<script setup lang="ts">
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import ImageSizeDialog from '@/components/editor/ImageSizeDialog.vue';
import MentionList from '@/components/editor/MentionList.vue';
import { useMentions } from '@/composables/useMentions';
import { useDates } from '@/composables/useDates';
import { requestJson } from '@/lib/http';
import {
    Bold,
    Code,
    EyeOff,
    ImageIcon,
    Italic,
    Letter,
    LinkIcon,
    ListUl,
    Phone,
    QuoteLeft,
    Speech,
    Strikethrough,
    Terminal,
    Underline,
    Upload,
} from '@/lib/icons';
import type { Colours } from '@/lib/preview';
import { finishPreview, previewInto } from '@/lib/preview';
import type { UploadCard } from '@/types/forums';

/**
 * The writing box for posts: a plain-text editor for BBCode and Markdown,
 * with a formatting toolbar that inserts BBCode, a live preview rendered
 * by the same formatter as the server, the image-size tool, and drafts
 * that save themselves every few seconds.
 */
const model = defineModel<string>({ required: true });

const props = withDefaults(
    defineProps<{
        id: string;
        label: string;
        rows?: number;
        error?: string;
        flavour?: 'mixed' | 'mybb';
        /** forum:{id}, thread:{id} or post:{id}; turns on auto-saved drafts */
        draftKey?: string;
        draftSubject?: string;
        draftIdentity?: string;
        draftSavedAt?: string | null;
        /** Who the post is written as, for the preview's colours. */
        poster?: { name: string; colours: Colours | null };
    }>(),
    { rows: 8, flavour: 'mixed' },
);

const textarea = ref<HTMLTextAreaElement | null>(null);
const previewEl = ref<HTMLElement | null>(null);
const showPreview = ref(false);
const previewError = ref('');
const imageOpen = ref(false);

// @mentions: typing @ suggests accounts and approved characters.
const mentions = useMentions(textarea, model, props.id);

/* Toolbar ---------------------------------------------------------- */

function wrap(open: string, close: string, placeholder = ''): void {
    const el = textarea.value;

    if (!el) {
        return;
    }

    const start = el.selectionStart;
    const end = el.selectionEnd;
    const selected = model.value.slice(start, end) || placeholder;
    model.value =
        model.value.slice(0, start) +
        open +
        selected +
        close +
        model.value.slice(end);

    void nextTick(() => {
        el.focus();
        el.setSelectionRange(
            start + open.length,
            start + open.length + selected.length,
        );
    });
}

function insert(text: string): void {
    wrap(text, '');
}

function link(): void {
    const el = textarea.value;
    const selected = el
        ? model.value.slice(el.selectionStart, el.selectionEnd)
        : '';

    if (/^https?:\/\//i.test(selected)) {
        wrap('[url]', '[/url]');
    } else {
        wrap('[url=https://]', '[/url]', 'link text');
    }
}

function list(): void {
    wrap('[list]\n[*]', '\n[/list]', 'item');
}

/* Uploads ---------------------------------------------------------- */

const fileInput = ref<HTMLInputElement | null>(null);
const uploading = ref(false);
const uploadError = ref('');

async function upload(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const files = [...(input.files ?? [])];
    input.value = '';
    uploadError.value = '';

    for (const file of files) {
        uploading.value = true;
        const data = new FormData();
        data.append('file', file);

        try {
            const card = await requestJson<UploadCard>(
                'POST',
                '/uploads',
                data,
            );
            insert(`${card.bbcode}\n`);
        } catch (e) {
            uploadError.value =
                e instanceof Error ? e.message : 'The upload failed.';
        } finally {
            uploading.value = false;
        }
    }
}

function insertImage(code: string): void {
    imageOpen.value = false;
    insert(code);
}

type Tool = { label: string; icon: unknown; run: () => void; text?: string };

const tools: Tool[][] = [
    [
        { label: 'Bold', icon: Bold, run: () => wrap('[b]', '[/b]') },
        { label: 'Italic', icon: Italic, run: () => wrap('[i]', '[/i]') },
        { label: 'Underline', icon: Underline, run: () => wrap('[u]', '[/u]') },
        {
            label: 'Strikethrough',
            icon: Strikethrough,
            run: () => wrap('[s]', '[/s]'),
        },
    ],
    [
        {
            label: 'Quote',
            icon: QuoteLeft,
            run: () => wrap('[quote]', '[/quote]'),
        },
        {
            label: 'Spoiler',
            icon: EyeOff,
            run: () => wrap('[spoiler]', '[/spoiler]'),
            text: 'Spoiler',
        },
        { label: 'Link', icon: LinkIcon, run: link, text: 'Link' },
        { label: 'List', icon: ListUl, run: list },
        { label: 'Code', icon: Code, run: () => wrap('[code]', '[/code]') },
    ],
    [
        {
            label: 'Speech, in your character’s colour',
            icon: Speech,
            run: () => wrap('[speech]', '[/speech]'),
            text: 'Speech',
        },
        {
            label: 'Text message, monospaced',
            icon: Phone,
            run: () => wrap('[text]', '[/text]'),
            text: 'Text',
        },
        {
            label: 'Letter, handwritten',
            icon: Letter,
            run: () => wrap('[letter]', '[/letter]'),
            text: 'Letter',
        },
        {
            label: 'The Scroll, a terminal panel',
            icon: Terminal,
            run: () => wrap('[scroll]', '[/scroll]'),
            text: 'Scroll',
        },
    ],
];

/* Live preview ----------------------------------------------------- */

let previewTimer: number | undefined;

async function renderPreview(): Promise<void> {
    if (!showPreview.value || !previewEl.value) {
        return;
    }

    try {
        await previewInto(
            previewEl.value,
            model.value,
            props.flavour,
            props.poster?.colours?.id ?? null,
        );
        await finishPreview(
            previewEl.value,
            props.poster ?? { name: '', colours: null },
        );
        previewError.value = '';
    } catch (e) {
        previewError.value =
            e instanceof Error ? e.message : 'The preview could not load.';
    }
}

watch([model, showPreview, () => props.poster], () => {
    window.clearTimeout(previewTimer);
    previewTimer = window.setTimeout(() => void renderPreview(), 600);
});

watch(showPreview, async (open) => {
    if (open) {
        await nextTick();
        void renderPreview();
    }
});

/* Drafts ----------------------------------------------------------- */

const { relative } = useDates();
const savedAt = ref<string | null>(props.draftSavedAt ?? null);
const saving = ref(false);
const saveError = ref(false);
const now = ref(Date.now());
let draftTimer: number | undefined;
let clock: number | undefined;
onMounted(() => {
    clock = window.setInterval(() => (now.value = Date.now()), 15000);
});

async function saveDraft(): Promise<void> {
    if (!props.draftKey) {
        return;
    }

    saving.value = true;

    try {
        const result = await requestJson<{ savedAt: string | null }>(
            'PUT',
            '/forums/drafts',
            {
                key: props.draftKey,
                message: model.value,
                subject: props.draftSubject ?? null,
                identity: props.draftIdentity ?? null,
            },
        );
        savedAt.value = result.savedAt;
        saveError.value = false;
    } catch {
        saveError.value = true;
    } finally {
        saving.value = false;
    }
}

watch([model, () => props.draftSubject, () => props.draftIdentity], () => {
    if (!props.draftKey) {
        return;
    }

    window.clearTimeout(draftTimer);
    draftTimer = window.setTimeout(() => void saveDraft(), 3000);
});

const draftStatus = computed(() => {
    void now.value;

    if (!props.draftKey) {
        return '';
    }

    if (saveError.value) {
        return 'Draft not saved: check your connection';
    }

    if (saving.value) {
        return 'Saving draft…';
    }

    return savedAt.value ? `Draft saved ${relative(savedAt.value)}` : '';
});

onBeforeUnmount(() => {
    window.clearTimeout(previewTimer);
    window.clearTimeout(draftTimer);
    window.clearInterval(clock);
});

defineExpose({
    insert,
    focus: () => textarea.value?.focus(),
    saveNow: () => saveDraft(),
});

const toolButton =
    'flex h-10 min-w-10 items-center justify-center gap-1.5 rounded border-0 bg-transparent px-2.5 text-[13px] font-semibold text-ink hover:bg-chip';
</script>

<template>
    <div class="flex flex-col">
        <div class="mb-1.5 flex min-h-5 justify-end">
            <span class="text-[13px] text-subtle" aria-live="polite">{{
                draftStatus
            }}</span>
        </div>
        <div
            role="toolbar"
            :aria-label="`Formatting for ${label}`"
            :aria-controls="id"
            class="relative flex flex-wrap gap-1 rounded-t border border-b-0 border-line bg-chip/40 p-1.5"
        >
            <template v-for="(group, g) in tools" :key="g">
                <span
                    v-if="g > 0"
                    class="mx-0.5 w-px self-stretch bg-line"
                    aria-hidden="true"
                />
                <button
                    v-for="tool in group"
                    :key="tool.label"
                    type="button"
                    :class="toolButton"
                    :aria-label="tool.text ? undefined : tool.label"
                    :title="tool.label"
                    @click="tool.run"
                >
                    <component :is="tool.icon" class="size-[15px]" />
                    <span v-if="tool.text">{{ tool.text }}</span>
                </button>
            </template>
            <span class="mx-0.5 w-px self-stretch bg-line" aria-hidden="true" />
            <button
                type="button"
                :class="[toolButton, imageOpen ? 'bg-chip' : '']"
                :aria-expanded="imageOpen ? 'true' : 'false'"
                @click="imageOpen = !imageOpen"
            >
                <ImageIcon class="size-[15px]" />
                <span>Image size</span>
            </button>
            <button
                type="button"
                :class="toolButton"
                :disabled="uploading"
                @click="fileInput?.click()"
            >
                <Upload class="size-[15px]" />
                <span>{{ uploading ? 'Uploading…' : 'Upload' }}</span>
            </button>
            <input
                ref="fileInput"
                type="file"
                multiple
                class="sr-only"
                tabindex="-1"
                aria-hidden="true"
                @change="upload"
            />
            <slot name="tools" :insert="insert" />
            <ImageSizeDialog
                v-if="imageOpen"
                @insert="insertImage"
                @close="imageOpen = false"
            />
        </div>
        <label :for="id" class="sr-only">{{ label }}</label>
        <textarea
            :id="id"
            ref="textarea"
            v-model="model"
            :rows="rows"
            placeholder="Write your post. BBCode and Markdown both work. Type @ to mention someone."
            class="resize-y rounded-b border border-line bg-ground p-3 text-base leading-relaxed text-ink"
            :aria-invalid="error ? 'true' : undefined"
            v-bind="mentions.inputAttrs.value"
            @input="mentions.update"
            @click="mentions.update"
            @keydown="mentions.keydown"
            @blur="mentions.close"
        />
        <MentionList :mentions="mentions" />
        <p v-if="error" class="mt-1 text-sm text-destructive">{{ error }}</p>
        <p
            v-if="uploadError"
            class="mt-1 text-sm text-destructive"
            role="alert"
        >
            {{ uploadError }}
        </p>

        <div class="mt-2 flex justify-end">
            <button
                type="button"
                class="min-h-10 rounded border border-line bg-surface px-4 text-sm font-semibold text-ink hover:bg-chip"
                :aria-expanded="showPreview ? 'true' : 'false'"
                :aria-controls="`${id}-preview`"
                @click="showPreview = !showPreview"
            >
                {{ showPreview ? 'Hide preview' : 'Preview' }}
            </button>
        </div>
        <section
            v-show="showPreview"
            :id="`${id}-preview`"
            aria-label="Preview"
            class="mt-2 rounded border border-dashed border-line p-4"
        >
            <p v-if="previewError" class="m-0 text-sm text-destructive">
                {{ previewError }}
            </p>
            <div
                ref="previewEl"
                class="fa-post text-[17px] leading-[1.7]"
                aria-live="polite"
            />
        </section>
    </div>
</template>
