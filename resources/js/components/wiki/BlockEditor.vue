<script setup lang="ts">
import { DragHandle } from '@tiptap/extension-drag-handle-vue-3';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { blockExtensions } from '@/components/wiki/blocks';
import ImageDialog from '@/components/wiki/ImageDialog.vue';
import LinkDialog from '@/components/wiki/LinkDialog.vue';
import {
    imagePicker,
    linkPicker,
    pickImage,
    pickLink,
} from '@/components/wiki/pickers';
import { useDates } from '@/composables/useDates';
import { requestJson } from '@/lib/http';
import {
    Bold,
    ImageIcon,
    Italic,
    LinkIcon,
    ListIcon,
    ListUl,
    QuoteLeft,
    Strikethrough,
    Underline,
} from '@/lib/icons';

/**
 * The block editor for wiki, bio and site pages, built on Tiptap's
 * open-source parts: paragraphs, headings, lists, quotes, tables, images,
 * galleries, a cover, columns, callouts, Quick facts, YouTube videos and,
 * for Wiki editors, the HTML block. Blocks drag to reorder. Drafts save
 * themselves every few seconds.
 */
const model = defineModel<string>({ required: true });

const props = defineProps<{
    label: string;
    allowHtml: boolean;
    unsplash: boolean;
    draftKey?: string;
    draftTitle?: string;
    draftSavedAt?: string | null;
}>();

const editor = useEditor({
    content: model.value,
    extensions: blockExtensions({ allowHtml: props.allowHtml }),
    editorProps: {
        attributes: {
            class: 'fa-wiki',
            'aria-label': props.label,
            'aria-multiline': 'true',
            role: 'textbox',
        },
    },
    onUpdate: ({ editor: e }) => {
        model.value = e.getHTML();
    },
});

// A restored draft replaces the content from outside.
watch(model, (value) => {
    if (editor.value && value !== editor.value.getHTML()) {
        editor.value.commands.setContent(value, { emitUpdate: false });
    }
});

const block = computed(() => {
    const e = editor.value;

    if (!e) {
        return 'paragraph';
    }

    for (const level of [2, 3, 4]) {
        if (e.isActive('heading', { level })) {
            return `h${level}`;
        }
    }

    return 'paragraph';
});

function setBlock(value: string): void {
    const chain = editor.value?.chain().focus();

    if (!chain) {
        return;
    }

    if (value === 'paragraph') {
        chain.setParagraph().run();
    } else {
        chain
            .toggleHeading({ level: Number(value.slice(1)) as 2 | 3 | 4 })
            .run();
    }
}

async function link(): Promise<void> {
    const e = editor.value;

    if (!e) {
        return;
    }

    const { from, to } = e.state.selection;
    const text = e.state.doc.textBetween(from, to, ' ');
    const picked = await pickLink(text, e.getAttributes('link').href ?? '');

    if (picked === null) {
        e.commands.focus();

        return;
    }

    if (picked.href === '') {
        e.chain().focus().extendMarkRange('link').unsetLink().run();
    } else if (from === to) {
        e.chain()
            .focus()
            .insertContent({
                type: 'text',
                text: picked.label ?? picked.href,
                marks: [{ type: 'link', attrs: { href: picked.href } }],
            })
            .run();
    } else {
        e.chain()
            .focus()
            .extendMarkRange('link')
            .setLink({ href: picked.href })
            .run();
    }
}

async function insertImage(): Promise<void> {
    const image = await pickImage();

    if (image) {
        editor.value
            ?.chain()
            .focus()
            .insertContent({
                type: 'imageFigure',
                attrs: {
                    src: image.src,
                    alt: image.alt,
                    unsplashName: image.unsplash?.name ?? null,
                    unsplashUser: image.unsplash?.userUrl ?? null,
                    unsplashPhoto: image.unsplash?.photoUrl ?? null,
                },
            })
            .run();
    }
}

const columns = (n: number) => ({
    type: 'columns',
    content: Array.from({ length: n }, () => ({
        type: 'column',
        content: [{ type: 'paragraph' }],
    })),
});

const inserts = computed(() => [
    { key: 'image', label: 'Image', run: () => void insertImage() },
    {
        key: 'gallery',
        label: 'Gallery',
        run: () => insert({ type: 'gallery', attrs: { images: [] } }),
    },
    {
        key: 'cover',
        label: 'Cover image',
        run: () => insert({ type: 'cover' }),
    },
    {
        key: 'table',
        label: 'Table',
        run: () =>
            editor.value
                ?.chain()
                .focus()
                .insertTable({ rows: 3, cols: 3, withHeaderRow: true })
                .run(),
    },
    { key: 'col2', label: 'Two columns', run: () => insert(columns(2)) },
    { key: 'col3', label: 'Three columns', run: () => insert(columns(3)) },
    {
        key: 'callout',
        label: 'Callout',
        run: () =>
            insert({
                type: 'callout',
                content: [{ type: 'paragraph' }],
            }),
    },
    {
        key: 'facts',
        label: 'Quick facts',
        run: () =>
            insert({
                type: 'quickFacts',
                attrs: { rows: [{ label: '', value: '' }] },
            }),
    },
    {
        key: 'embed',
        label: 'YouTube video',
        run: () => insert({ type: 'embed' }),
    },
    {
        key: 'hr',
        label: 'Divider',
        run: () => editor.value?.chain().focus().setHorizontalRule().run(),
    },
    ...(props.allowHtml
        ? [
              {
                  key: 'html',
                  label: 'HTML',
                  run: () =>
                      insert({ type: 'htmlBlock', attrs: { source: '' } }),
              },
          ]
        : []),
]);

function insert(content: Record<string, unknown>): void {
    editor.value?.chain().focus().insertContent(content).run();
}

function onInsert(event: Event): void {
    const select = event.target as HTMLSelectElement;
    inserts.value.find((i) => i.key === select.value)?.run();
    select.value = '';
}

const inTable = computed(() => editor.value?.isActive('table') ?? false);

// Drafts save themselves a few seconds after you stop typing.
const { relative } = useDates();
const savedAt = ref<string | null>(props.draftSavedAt ?? null);
const saving = ref(false);
const saveError = ref(false);
const now = ref(Date.now());
let draftTimer: number | undefined;
let clock: number | undefined;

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
                subject: props.draftTitle ?? null,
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

watch([model, () => props.draftTitle], () => {
    if (!props.draftKey) {
        return;
    }

    window.clearTimeout(draftTimer);
    draftTimer = window.setTimeout(() => void saveDraft(), 4000);
});

onMounted(() => {
    clock = window.setInterval(() => (now.value = Date.now()), 15000);
});

onBeforeUnmount(() => {
    window.clearTimeout(draftTimer);
    window.clearInterval(clock);
    editor.value?.destroy();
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

defineExpose({ cancelDraft: () => window.clearTimeout(draftTimer) });

const tool =
    'flex size-10 items-center justify-center rounded text-ink hover:bg-chip aria-pressed:bg-chip disabled:opacity-40';
const select =
    'min-h-10 rounded border border-line bg-ground px-2 text-sm font-semibold text-ink';
const small =
    'min-h-9 rounded px-2.5 text-[13px] font-semibold text-link hover:text-link-hover';
</script>

<template>
    <div class="flex flex-col rounded border border-line bg-surface">
        <div
            role="toolbar"
            :aria-label="`${label} formatting`"
            class="sticky top-0 z-10 flex flex-wrap items-center gap-1 rounded-t border-b border-line bg-surface p-2"
        >
            <label class="sr-only" for="block-type">Block type</label>
            <select
                id="block-type"
                :value="block"
                :class="select"
                @change="setBlock(($event.target as HTMLSelectElement).value)"
            >
                <option value="paragraph">Paragraph</option>
                <option value="h2">Heading</option>
                <option value="h3">Subheading</option>
                <option value="h4">Small heading</option>
            </select>
            <button
                type="button"
                :class="tool"
                aria-label="Bold"
                :aria-pressed="editor?.isActive('bold') ? 'true' : 'false'"
                @click="editor?.chain().focus().toggleBold().run()"
            >
                <Bold />
            </button>
            <button
                type="button"
                :class="tool"
                aria-label="Italic"
                :aria-pressed="editor?.isActive('italic') ? 'true' : 'false'"
                @click="editor?.chain().focus().toggleItalic().run()"
            >
                <Italic />
            </button>
            <button
                type="button"
                :class="tool"
                aria-label="Underline"
                :aria-pressed="editor?.isActive('underline') ? 'true' : 'false'"
                @click="editor?.chain().focus().toggleUnderline().run()"
            >
                <Underline />
            </button>
            <button
                type="button"
                :class="tool"
                aria-label="Strikethrough"
                :aria-pressed="editor?.isActive('strike') ? 'true' : 'false'"
                @click="editor?.chain().focus().toggleStrike().run()"
            >
                <Strikethrough />
            </button>
            <button
                type="button"
                :class="tool"
                aria-label="Link"
                :aria-pressed="editor?.isActive('link') ? 'true' : 'false'"
                @click="link"
            >
                <LinkIcon />
            </button>
            <button
                type="button"
                :class="tool"
                aria-label="Bulleted list"
                :aria-pressed="
                    editor?.isActive('bulletList') ? 'true' : 'false'
                "
                @click="editor?.chain().focus().toggleBulletList().run()"
            >
                <ListUl />
            </button>
            <button
                type="button"
                :class="tool"
                aria-label="Numbered list"
                :aria-pressed="
                    editor?.isActive('orderedList') ? 'true' : 'false'
                "
                @click="editor?.chain().focus().toggleOrderedList().run()"
            >
                <ListIcon />
            </button>
            <button
                type="button"
                :class="tool"
                aria-label="Quote"
                :aria-pressed="
                    editor?.isActive('blockquote') ? 'true' : 'false'
                "
                @click="editor?.chain().focus().toggleBlockquote().run()"
            >
                <QuoteLeft />
            </button>
            <button
                type="button"
                :class="tool"
                aria-label="Image"
                @click="insertImage"
            >
                <ImageIcon />
            </button>
            <label class="sr-only" for="block-insert">Add a block</label>
            <select id="block-insert" :class="select" @change="onInsert">
                <option value="">Add a block…</option>
                <option v-for="i in inserts" :key="i.key" :value="i.key">
                    {{ i.label }}
                </option>
            </select>
            <button
                type="button"
                :class="[tool, 'w-auto px-2 text-sm font-semibold']"
                :disabled="!editor?.can().undo()"
                @click="editor?.chain().focus().undo().run()"
            >
                Undo
            </button>
            <button
                type="button"
                :class="[tool, 'w-auto px-2 text-sm font-semibold']"
                :disabled="!editor?.can().redo()"
                @click="editor?.chain().focus().redo().run()"
            >
                Redo
            </button>
        </div>
        <div
            v-if="inTable"
            class="flex flex-wrap gap-1 border-b border-line px-2 py-1"
            role="toolbar"
            aria-label="Table"
        >
            <button
                type="button"
                :class="small"
                @click="editor?.chain().focus().addRowAfter().run()"
            >
                Add row
            </button>
            <button
                type="button"
                :class="small"
                @click="editor?.chain().focus().addColumnAfter().run()"
            >
                Add column
            </button>
            <button
                type="button"
                :class="small"
                @click="editor?.chain().focus().deleteRow().run()"
            >
                Remove row
            </button>
            <button
                type="button"
                :class="small"
                @click="editor?.chain().focus().deleteColumn().run()"
            >
                Remove column
            </button>
            <button
                type="button"
                :class="small"
                @click="editor?.chain().focus().toggleHeaderRow().run()"
            >
                Header row
            </button>
            <button
                type="button"
                :class="small"
                @click="editor?.chain().focus().deleteTable().run()"
            >
                Remove table
            </button>
        </div>
        <div class="relative px-4 py-4 sm:pl-10">
            <DragHandle v-if="editor" :editor="editor">
                <span class="wiki-drag-handle" title="Drag to move this block"
                    >⋮⋮</span
                >
            </DragHandle>
            <EditorContent :editor="editor" />
        </div>
        <p
            v-if="draftStatus"
            class="m-0 border-t border-line px-4 py-2 text-[12px] text-subtle"
            aria-live="polite"
        >
            {{ draftStatus }}
        </p>
        <ImageDialog v-if="imagePicker.open" :unsplash="unsplash" />
        <LinkDialog v-if="linkPicker.open" />
    </div>
</template>
