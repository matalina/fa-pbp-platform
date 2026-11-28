<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import ThreadPicker from '@/components/forums/ThreadPicker.vue';

/**
 * The storyline around a thread ("Follows: …" / "Continued in: …") and,
 * for its starter and moderators, the Complete and Closed tags and the
 * links' editor.
 */
type StoryLink = { linkId: number; id: number; subject: string; url: string };

const props = defineProps<{
    threadId: number;
    links: { follows: StoryLink[]; continuedIn: StoryLink[] };
    isComplete: boolean;
    isSceneClosed: boolean;
    canEdit: boolean;
}>();

const editing = ref(false);
const picked = ref<{ id: number; subject: string; forum: string } | null>(null);
const linkForm = useForm({ thread: 0, direction: 'follows' });

function setTags(complete: boolean, closed: boolean): void {
    router.put(
        `/forums/t/${props.threadId}/tags`,
        { complete, closed },
        { preserveScroll: true },
    );
}

function addLink(): void {
    if (!picked.value) {
        return;
    }

    linkForm.thread = picked.value.id;
    linkForm.post(`/forums/t/${props.threadId}/links`, {
        preserveScroll: true,
        onSuccess: () => {
            picked.value = null;
        },
    });
}

function removeLink(link: StoryLink): void {
    router.delete(`/forums/links/${link.linkId}`, { preserveScroll: true });
}
</script>

<template>
    <div
        v-if="links.follows.length || links.continuedIn.length || canEdit"
        class="flex flex-col gap-3"
    >
        <nav
            v-if="links.follows.length || links.continuedIn.length"
            aria-label="Storyline"
            class="flex flex-col gap-1 rounded border border-line bg-surface px-4 py-3 text-sm"
        >
            <p
                v-for="link in links.follows"
                :key="`f${link.linkId}`"
                class="m-0"
            >
                <span class="font-semibold text-subtle">Follows:</span>
                <Link :href="link.url" class="ml-1 font-semibold">{{
                    link.subject
                }}</Link>
                <button
                    v-if="editing"
                    type="button"
                    class="ml-2 min-h-9 text-xs font-semibold text-link"
                    @click="removeLink(link)"
                >
                    Remove link
                </button>
            </p>
            <p
                v-for="link in links.continuedIn"
                :key="`c${link.linkId}`"
                class="m-0"
            >
                <span class="font-semibold text-subtle">Continued in:</span>
                <Link :href="link.url" class="ml-1 font-semibold">{{
                    link.subject
                }}</Link>
                <button
                    v-if="editing"
                    type="button"
                    class="ml-2 min-h-9 text-xs font-semibold text-link"
                    @click="removeLink(link)"
                >
                    Remove link
                </button>
            </p>
        </nav>

        <div v-if="canEdit">
            <button
                type="button"
                class="min-h-11 rounded text-sm font-semibold text-link"
                :aria-expanded="editing"
                :aria-controls="`story-edit-${threadId}`"
                @click="editing = !editing"
            >
                {{ editing ? 'Done' : 'Storyline and tags' }}
            </button>

            <div
                v-show="editing"
                :id="`story-edit-${threadId}`"
                class="mt-2 flex flex-col gap-4 rounded border border-line bg-surface p-4"
            >
                <fieldset class="m-0 flex flex-col gap-2 border-0 p-0">
                    <legend class="mb-1 font-semibold">Tags</legend>
                    <label class="flex min-h-11 items-center gap-3">
                        <input
                            type="checkbox"
                            class="size-[18px] accent-brand"
                            :checked="isComplete"
                            @change="
                                setTags(
                                    ($event.target as HTMLInputElement).checked,
                                    isSceneClosed,
                                )
                            "
                        />
                        <span
                            >Complete
                            <span class="block text-sm text-subtle"
                                >The scene is finished.</span
                            ></span
                        >
                    </label>
                    <label class="flex min-h-11 items-center gap-3">
                        <input
                            type="checkbox"
                            class="size-[18px] accent-brand"
                            :checked="isSceneClosed"
                            @change="
                                setTags(
                                    isComplete,
                                    ($event.target as HTMLInputElement).checked,
                                )
                            "
                        />
                        <span
                            >Closed
                            <span class="block text-sm text-subtle"
                                >Not open to new characters joining. People can
                                still reply.</span
                            ></span
                        >
                    </label>
                </fieldset>

                <form class="flex flex-col gap-3" @submit.prevent="addLink">
                    <fieldset class="m-0 flex flex-col gap-2 border-0 p-0">
                        <legend class="mb-1 font-semibold">
                            Link another thread
                        </legend>
                        <label class="flex min-h-9 items-center gap-3">
                            <input
                                v-model="linkForm.direction"
                                type="radio"
                                value="follows"
                                class="size-[18px] accent-brand"
                            />
                            This thread follows it
                        </label>
                        <label class="flex min-h-9 items-center gap-3">
                            <input
                                v-model="linkForm.direction"
                                type="radio"
                                value="precedes"
                                class="size-[18px] accent-brand"
                            />
                            It continues this thread
                        </label>
                    </fieldset>
                    <ThreadPicker
                        :id="`story-pick-${threadId}`"
                        v-model="picked"
                        label="Thread"
                    />
                    <p
                        v-if="linkForm.errors.thread"
                        class="m-0 text-sm text-destructive"
                    >
                        {{ linkForm.errors.thread }}
                    </p>
                    <div>
                        <button
                            type="submit"
                            :disabled="!picked || linkForm.processing"
                            class="min-h-11 rounded border border-line bg-ground px-4 text-sm font-semibold text-ink hover:bg-chip disabled:opacity-60"
                        >
                            Add link
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
