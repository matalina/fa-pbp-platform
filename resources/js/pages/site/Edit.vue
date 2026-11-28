<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PageHead from '@/components/PageHead.vue';
import BlockEditor from '@/components/wiki/BlockEditor.vue';
import type { SiteSection } from '@/types/site';
import type { EditorOptions, SavedDraft } from '@/types/wiki';

/**
 * Writing a main site page with the wiki's block editor, and its
 * settings beside it (title, address, summary, section, draft). The
 * pages that always exist keep their address.
 */
const props = defineProps<{
    page: {
        id: number | null;
        url: string | null;
        title: string;
        slug: string | null;
        content: string;
        summary: string | null;
        section: string | null;
        position: number;
        isDraft: boolean;
        isSystem: boolean;
        isSection: boolean;
        isHome: boolean;
    };
    sections: SiteSection[];
    draftKey: string;
    draft: SavedDraft;
    editor: EditorOptions;
}>();

const form = useForm({
    title: props.page.title,
    slug: props.page.slug ?? '',
    content: props.page.content,
    summary: props.page.summary ?? '',
    section: props.page.section ?? '',
    position: props.page.position,
    is_draft: props.page.isDraft,
    note: '',
});

const editorRef = ref<InstanceType<typeof BlockEditor> | null>(null);
const showDraft = ref(
    props.draft !== null && props.draft.message !== props.page.content,
);

function restoreDraft(): void {
    if (props.draft) {
        form.content = props.draft.message;
        form.title = props.draft.subject || form.title;
    }

    showDraft.value = false;
}

function save(): void {
    editorRef.value?.cancelDraft();
    const options = { preserveScroll: true };
    const data = form.transform((d) => ({
        ...d,
        section: d.section === '' ? null : d.section,
    }));

    if (props.page.id) {
        data.put(`/pages/${props.page.slug}`, options);
    } else {
        data.post('/pages', options);
    }
}

const heading = computed(() =>
    props.page.id ? `Editing ${props.page.title}` : 'New site page',
);
const canFile = computed(() => !props.page.isSection && !props.page.isHome);

const input =
    'min-h-11 w-full rounded border border-line bg-ground px-3 text-[15px] text-ink';
const labelClass = 'flex flex-col gap-1.5 text-[13px] font-semibold';
const error = 'm-0 text-sm text-destructive';
</script>

<template>
    <PageHead :title="heading" noindex />

    <form class="flex flex-col gap-5" @submit.prevent="save">
        <div
            class="flex flex-wrap items-end justify-between gap-3 border-b-2 border-brand pb-4"
        >
            <div class="flex flex-col gap-2">
                <nav aria-label="Breadcrumb" class="text-[13px] text-subtle">
                    <Link href="/pages">Site pages</Link>
                    <template v-if="page.url">
                        › <Link :href="page.url">{{ page.title }}</Link>
                    </template>
                </nav>
                <h1 class="fa-heading m-0 text-[36px] leading-none">
                    {{ heading }}
                </h1>
            </div>
            <div class="flex gap-2">
                <Link
                    :href="page.url ?? '/pages'"
                    class="flex min-h-11 items-center rounded border border-line px-4 text-sm font-semibold text-ink no-underline"
                    >Cancel</Link
                >
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="min-h-11 rounded bg-action px-5 text-sm font-semibold text-white disabled:opacity-60"
                >
                    {{ page.id ? 'Save page' : 'Create page' }}
                </button>
            </div>
        </div>

        <div
            v-if="showDraft"
            role="status"
            class="flex flex-wrap items-center gap-3 rounded border border-line bg-amber-bg p-3 text-amber-ink"
        >
            <span>You have an unsaved draft of this page.</span>
            <button
                type="button"
                class="min-h-10 rounded border border-line bg-surface px-3 text-sm font-semibold text-ink"
                @click="restoreDraft"
            >
                Restore it
            </button>
            <button
                type="button"
                class="min-h-10 rounded px-3 text-sm font-semibold"
                @click="showDraft = false"
            >
                Keep the saved page
            </button>
        </div>

        <div class="flex flex-wrap items-start gap-6">
            <div class="flex min-w-0 flex-[999_1_560px] flex-col gap-4">
                <label :class="labelClass"
                    >Title
                    <input
                        v-model="form.title"
                        required
                        maxlength="200"
                        :class="[input, 'font-display text-2xl font-bold']"
                    />
                </label>
                <p v-if="form.errors.title" :class="error">
                    {{ form.errors.title }}
                </p>
                <p
                    v-if="page.isHome"
                    class="m-0 rounded border border-line bg-surface p-3 text-sm"
                >
                    The home page shows this page’s summary under its title, and
                    a cover image as the first block becomes its background. The
                    blocks themselves aren’t shown there.
                </p>
                <BlockEditor
                    ref="editorRef"
                    v-model="form.content"
                    label="Page content"
                    :allow-html="editor.allowHtml"
                    :unsplash="editor.unsplash"
                    :draft-key="draftKey"
                    :draft-title="form.title"
                    :draft-saved-at="draft?.savedAt ?? null"
                />
                <p v-if="form.errors.content" :class="error">
                    {{ form.errors.content }}
                </p>
            </div>

            <aside
                class="flex flex-[1_1_300px] flex-col gap-4 rounded border border-line bg-surface p-5"
            >
                <h2
                    class="m-0 font-display text-lg font-semibold tracking-[0.12em] text-subtle uppercase"
                >
                    Page settings
                </h2>
                <label v-if="!page.isSystem" :class="labelClass"
                    >Address
                    <span
                        class="flex items-center gap-1 font-normal text-subtle"
                        >/<input
                            v-model="form.slug"
                            :placeholder="page.id ? '' : 'made from the title'"
                            :class="input"
                    /></span>
                </label>
                <p v-else class="m-0 text-[13px] text-subtle">
                    Address: {{ page.url }} (this page always exists, so its
                    address stays)
                </p>
                <p v-if="form.errors.slug" :class="error">
                    {{ form.errors.slug }}
                </p>
                <label :class="labelClass"
                    >Summary (one or two sentences, for search engines, lists
                    and the home page’s cards)
                    <textarea
                        v-model="form.summary"
                        rows="3"
                        maxlength="300"
                        class="w-full rounded border border-line bg-ground p-3 text-[15px] text-ink"
                    />
                </label>
                <p v-if="form.errors.summary" :class="error">
                    {{ form.errors.summary }}
                </p>

                <template v-if="canFile">
                    <label :class="labelClass"
                        >Listed in section
                        <select v-model="form.section" :class="input">
                            <option value="">None</option>
                            <option
                                v-for="s in sections"
                                :key="s.value"
                                :value="s.value"
                            >
                                {{ s.label }}
                            </option>
                        </select>
                    </label>
                    <label v-if="form.section" :class="labelClass"
                        >Order in the section (lower comes first)
                        <input
                            v-model.number="form.position"
                            type="number"
                            min="0"
                            max="999"
                            :class="[input, 'w-28']"
                        />
                    </label>
                </template>

                <label
                    v-if="!page.isSystem"
                    class="flex min-h-8 items-center gap-2 text-sm font-semibold"
                >
                    <input
                        v-model="form.is_draft"
                        type="checkbox"
                        class="size-4"
                    />
                    Draft: only Site editors can see it
                </label>
                <label :class="labelClass"
                    >What you changed (optional, shown in the history)
                    <input v-model="form.note" maxlength="250" :class="input" />
                </label>
            </aside>
        </div>
    </form>
</template>
