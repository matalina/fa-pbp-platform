<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import PostEditor from '@/components/editor/PostEditor.vue';
import Breadcrumb from '@/components/forums/Breadcrumb.vue';
import ForumHead from '@/components/forums/ForumHead.vue';
import IdentitySelect from '@/components/forums/IdentitySelect.vue';
import ThreadPicker from '@/components/forums/ThreadPicker.vue';
import { computed, ref } from 'vue';
import { posterFor } from '@/lib/poster';
import type { Crumb, Draft, ForumKind, IdentityOption } from '@/types/forums';

const props = defineProps<{
    forum: { id: number; name: string; url: string; kind: ForumKind };
    breadcrumb: Crumb[];
    identities: IdentityOption[];
    default: string;
    allowsNsfw?: boolean;
    draft?: Draft | null;
}>();

const form = useForm({
    subject: props.draft?.subject ?? '',
    message: props.draft?.message ?? '',
    identity:
        props.draft?.identity &&
        props.identities.some((o) => o.value === props.draft?.identity)
            ? props.draft.identity
            : props.default,
    nsfw: false,
    follows: null as number | null,
    precedes: null as number | null,
    scene_closed: false,
});

// Linked threads: what this one follows, or comes before.
type Picked = { id: number; subject: string; forum: string } | null;
const follows = ref<Picked>(null);
const precedes = ref<Picked>(null);

const poster = computed(() => posterFor(props.identities, form.identity));

function submit(): void {
    form.follows = follows.value?.id ?? null;
    form.precedes = precedes.value?.id ?? null;
    form.post(`/forums/${props.forum.id}/threads`);
}
</script>

<template>
    <ForumHead :title="`New thread in ${forum.name}`" />

    <div class="flex flex-col gap-5">
        <Breadcrumb :crumbs="breadcrumb" current="New thread" />
        <h1 class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]">
            New thread
        </h1>

        <form
            class="flex flex-col gap-4 rounded border border-line bg-surface p-4 sm:px-6 sm:py-5"
            @submit.prevent="submit"
        >
            <div class="flex flex-col gap-1.5">
                <label
                    for="thread-subject"
                    class="text-[13px] font-semibold text-subtle"
                    >Title</label
                >
                <input
                    id="thread-subject"
                    v-model="form.subject"
                    maxlength="120"
                    required
                    class="min-h-11 rounded border border-line bg-ground px-3 text-[17px] text-ink"
                />
                <p v-if="form.errors.subject" class="text-sm text-destructive">
                    {{ form.errors.subject }}
                </p>
            </div>
            <IdentitySelect
                id="thread-identity"
                v-model="form.identity"
                :options="identities"
                :error="form.errors.identity"
            />
            <PostEditor
                id="thread-message"
                v-model="form.message"
                label="Your post"
                :rows="12"
                :draft-key="`forum:${forum.id}`"
                :draft-subject="form.subject"
                :draft-identity="form.identity"
                :draft-saved-at="draft?.savedAt ?? null"
                :poster="poster"
                :error="form.errors.message"
            />
            <details class="rounded border border-line px-3 py-2">
                <summary class="min-h-11 cursor-pointer py-2 font-semibold">
                    Storyline (optional)
                </summary>
                <div class="flex flex-col gap-4 pt-2 pb-3">
                    <p class="m-0 text-sm text-subtle">
                        Link this thread to another so the story reads in order.
                        Both threads show the link.
                    </p>
                    <ThreadPicker
                        id="thread-follows"
                        v-model="follows"
                        label="This thread follows"
                    />
                    <ThreadPicker
                        id="thread-precedes"
                        v-model="precedes"
                        label="This thread comes before"
                    />
                    <label class="flex min-h-11 items-center gap-2 text-sm">
                        <input
                            v-model="form.scene_closed"
                            type="checkbox"
                            class="size-[18px] accent-brand"
                        />
                        Closed: not open to new characters joining
                    </label>
                </div>
            </details>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <label
                    v-if="allowsNsfw"
                    class="flex min-h-11 items-center gap-2 text-sm"
                >
                    <input
                        v-model="form.nsfw"
                        type="checkbox"
                        class="size-[18px] accent-brand"
                    />
                    Mark this thread NSFW
                </label>
                <span v-else />
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="min-h-11 rounded bg-action px-[22px] text-[15px] font-semibold text-white disabled:opacity-60"
                >
                    Post thread
                </button>
            </div>
        </form>
    </div>
</template>
