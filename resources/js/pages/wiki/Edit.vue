<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AvatarPicker from '@/components/characters/AvatarPicker.vue';
import PageHead from '@/components/PageHead.vue';
import BlockEditor from '@/components/wiki/BlockEditor.vue';
import { requestJson } from '@/lib/http';
import type { EditorOptions, FlatCategory, SavedDraft } from '@/types/wiki';

/**
 * Writing a wiki page: the blocks, and the page's settings beside them
 * (title, address, summary, categories, past life, draft).
 */
const props = defineProps<{
    page: {
        id: number | null;
        url: string | null;
        title: string;
        slug: string | null;
        content: string;
        summary: string | null;
        categories: number[];
        isPastLife: boolean;
        pastLifeOf: { id: number; name: string } | null;
        pastLifeAvatar: string | null;
        isDraft: boolean;
        template: string | null;
    };
    categories: FlatCategory[];
    draftKey: string;
    draft: SavedDraft;
    editor: EditorOptions;
}>();

const form = useForm({
    title: props.page.title,
    slug: props.page.slug ?? '',
    content: props.page.content,
    summary: props.page.summary ?? '',
    categories: [...props.page.categories],
    is_past_life: props.page.isPastLife,
    past_life_of_id: props.page.pastLifeOf?.id ?? null,
    past_life_avatar: props.page.pastLifeAvatar,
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

    if (props.page.id) {
        form.put(`/wiki/${props.page.slug}`, options);
    } else {
        form.post('/wiki', options);
    }
}

// "Past life of": a current character, found by name.
const lifeQuery = ref(props.page.pastLifeOf?.name ?? '');
const lifeName = ref(props.page.pastLifeOf?.name ?? '');
const lifeResults = ref<{ id: number; name: string }[]>([]);
let lifeTimer: number | undefined;

function searchLife(): void {
    window.clearTimeout(lifeTimer);
    lifeTimer = window.setTimeout(async () => {
        if (lifeQuery.value.trim().length < 2) {
            lifeResults.value = [];

            return;
        }

        const found = await requestJson<
            { label: string; url: string; kind: string }[]
        >('GET', `/wiki/links?q=${encodeURIComponent(lifeQuery.value.trim())}`);
        lifeResults.value = found
            .filter((r) => r.kind === 'Character')
            .map((r) => ({
                id: Number(r.url.split('/')[2]),
                name: r.label,
            }));
    }, 250);
}

function pickLife(choice: { id: number; name: string } | null): void {
    form.past_life_of_id = choice?.id ?? null;
    lifeName.value = choice?.name ?? '';
    lifeQuery.value = choice?.name ?? '';
    lifeResults.value = [];
}

// A new category, added on the spot.
const newCategory = ref('');
const categoryList = ref<FlatCategory[]>([...props.categories]);
const categoryError = ref<string | null>(null);

async function addCategory(): Promise<void> {
    const name = newCategory.value.trim();

    if (!name) {
        return;
    }

    try {
        const made = await requestJson<{ id: number; name: string }>(
            'POST',
            '/wiki/categories',
            { name },
        );
        categoryList.value.push({
            id: made.id,
            name: made.name,
            depth: 0,
            parentId: null,
        });
        form.categories.push(made.id);
        newCategory.value = '';
        categoryError.value = null;
    } catch (e) {
        categoryError.value = (e as Error).message;
    }
}

const heading = computed(() =>
    props.page.id ? `Editing ${props.page.title}` : 'New wiki page',
);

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
                    <Link href="/wiki">Wiki</Link>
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
                    v-if="page.url"
                    :href="page.url"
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
                <label :class="labelClass"
                    >Address
                    <span
                        class="flex items-center gap-1 font-normal text-subtle"
                        >/wiki/<input
                            v-model="form.slug"
                            :placeholder="page.id ? '' : 'made from the title'"
                            :class="input"
                    /></span>
                </label>
                <p v-if="form.errors.slug" :class="error">
                    {{ form.errors.slug }}
                </p>
                <label :class="labelClass"
                    >Summary (one or two sentences, for search engines and
                    lists)
                    <textarea
                        v-model="form.summary"
                        rows="3"
                        maxlength="300"
                        class="w-full rounded border border-line bg-ground p-3 text-[15px] text-ink"
                    />
                </label>

                <fieldset class="m-0 flex flex-col gap-1.5 border-0 p-0">
                    <legend class="mb-1.5 text-[13px] font-semibold">
                        Categories
                    </legend>
                    <div
                        class="flex max-h-64 flex-col gap-0.5 overflow-y-auto rounded border border-line bg-ground p-2"
                    >
                        <label
                            v-for="c in categoryList"
                            :key="c.id"
                            class="flex min-h-8 items-center gap-2 text-sm"
                            :style="{ paddingLeft: `${c.depth * 16}px` }"
                        >
                            <input
                                v-model="form.categories"
                                type="checkbox"
                                :value="c.id"
                                class="size-4"
                            />
                            {{ c.name }}
                        </label>
                    </div>
                    <div class="flex gap-2">
                        <label for="new-category" class="sr-only"
                            >New category</label
                        >
                        <input
                            id="new-category"
                            v-model="newCategory"
                            placeholder="New category"
                            :class="input"
                            @keydown.enter.prevent="addCategory"
                        />
                        <button
                            type="button"
                            class="min-h-11 rounded border border-line px-3 text-sm font-semibold"
                            @click="addCategory"
                        >
                            Add
                        </button>
                    </div>
                    <p v-if="categoryError" :class="error">
                        {{ categoryError }}
                    </p>
                </fieldset>

                <label
                    class="flex min-h-8 items-center gap-2 text-sm font-semibold"
                >
                    <input
                        v-model="form.is_past_life"
                        type="checkbox"
                        class="size-4"
                    />
                    This page is a past life
                </label>
                <template v-if="form.is_past_life">
                    <div class="flex flex-col gap-1.5">
                        <label for="past-life-of" :class="labelClass"
                            >Past life of</label
                        >
                        <input
                            id="past-life-of"
                            v-model="lifeQuery"
                            autocomplete="off"
                            placeholder="A current character"
                            :class="input"
                            @input="searchLife"
                        />
                        <ul
                            v-if="lifeResults.length"
                            class="m-0 list-none rounded border border-line p-0"
                        >
                            <li v-for="r in lifeResults" :key="r.id">
                                <button
                                    type="button"
                                    class="min-h-10 w-full bg-transparent px-3 text-left text-sm hover:bg-chip"
                                    @click="pickLife(r)"
                                >
                                    {{ r.name }}
                                </button>
                            </li>
                        </ul>
                        <p class="m-0 text-[13px] text-subtle">
                            <template v-if="form.past_life_of_id"
                                >Linked to {{ lifeName }} ·
                                <button
                                    type="button"
                                    class="font-semibold text-link"
                                    @click="pickLife(null)"
                                >
                                    Unlink
                                </button></template
                            >
                            <template v-else
                                >Not linked to a current character.</template
                            >
                        </p>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <span class="text-[13px] font-semibold"
                            >Avatar, for posts in the Past Lives forum</span
                        >
                        <AvatarPicker
                            id="past-life-avatar"
                            v-model="form.past_life_avatar"
                            :initials="form.title.slice(0, 2).toUpperCase()"
                            :can-upload="true"
                            :error="form.errors.past_life_avatar"
                        />
                    </div>
                </template>

                <label
                    class="flex min-h-8 items-center gap-2 text-sm font-semibold"
                >
                    <input
                        v-model="form.is_draft"
                        type="checkbox"
                        class="size-4"
                    />
                    Draft: only Wiki editors can see it
                </label>
                <label :class="labelClass"
                    >What you changed (optional, shown in the history)
                    <input v-model="form.note" maxlength="250" :class="input" />
                </label>
            </aside>
        </div>
    </form>
</template>
