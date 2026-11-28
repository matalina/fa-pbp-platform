<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import PageHead from '@/components/PageHead.vue';
import BlockEditor from '@/components/wiki/BlockEditor.vue';
import type { EditorOptions, SavedDraft } from '@/types/wiki';

/**
 * A character's bio page in the block editor: biography, history,
 * relationships, images, anything. The suggested sections are only a
 * start; keep, change or delete any of them.
 */
const props = defineProps<{
    character: { id: number; name: string; url: string };
    content: string;
    isNew: boolean;
    draftKey: string;
    draft: SavedDraft;
    editor: EditorOptions;
}>();

const form = useForm({ content: props.content, note: '' });
const editorRef = ref<InstanceType<typeof BlockEditor> | null>(null);
const showDraft = ref(
    props.draft !== null && props.draft.message !== props.content,
);

function save(): void {
    editorRef.value?.cancelDraft();
    form.put(`/characters/${props.character.id}/bio`, { preserveScroll: true });
}
</script>

<template>
    <PageHead :title="`${character.name}’s bio`" noindex />

    <form class="flex flex-col gap-5" @submit.prevent="save">
        <div
            class="flex flex-wrap items-end justify-between gap-3 border-b-2 border-brand pb-4"
        >
            <div class="flex flex-col gap-2">
                <nav aria-label="Breadcrumb" class="text-[13px] text-subtle">
                    <Link href="/characters">Characters</Link> ›
                    <Link :href="character.url">{{ character.name }}</Link>
                </nav>
                <h1 class="fa-heading m-0 text-[36px] leading-none">Bio</h1>
                <p v-if="isNew" class="m-0 text-[15px] text-subtle">
                    The headings are suggestions: fill in what you like and
                    delete the rest.
                </p>
            </div>
            <div class="flex gap-2">
                <Link
                    :href="character.url"
                    class="flex min-h-11 items-center rounded border border-line px-4 text-sm font-semibold text-ink no-underline"
                    >Cancel</Link
                >
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="min-h-11 rounded bg-action px-5 text-sm font-semibold text-white disabled:opacity-60"
                >
                    Save bio
                </button>
            </div>
        </div>

        <div
            v-if="showDraft"
            role="status"
            class="flex flex-wrap items-center gap-3 rounded border border-line bg-amber-bg p-3 text-amber-ink"
        >
            <span>You have an unsaved draft of this bio.</span>
            <button
                type="button"
                class="min-h-10 rounded border border-line bg-surface px-3 text-sm font-semibold text-ink"
                @click="
                    form.content = draft?.message ?? form.content;
                    showDraft = false;
                "
            >
                Restore it
            </button>
            <button
                type="button"
                class="min-h-10 rounded px-3 text-sm font-semibold"
                @click="showDraft = false"
            >
                Keep the saved bio
            </button>
        </div>

        <BlockEditor
            ref="editorRef"
            v-model="form.content"
            label="Bio"
            :allow-html="false"
            :unsplash="editor.unsplash"
            :draft-key="draftKey"
            :draft-saved-at="draft?.savedAt ?? null"
        />
        <p v-if="form.errors.content" class="m-0 text-sm text-destructive">
            {{ form.errors.content }}
        </p>
        <label
            class="flex max-w-[520px] flex-col gap-1.5 text-[13px] font-semibold"
            >What you changed (optional, shown in the history)
            <input
                v-model="form.note"
                maxlength="250"
                class="min-h-11 w-full rounded border border-line bg-ground px-3 text-[15px] text-ink"
            />
        </label>
    </form>
</template>
