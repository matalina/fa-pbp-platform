<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, nextTick } from 'vue';
import PostEditor from '@/components/editor/PostEditor.vue';
import IdentitySelect from '@/components/forums/IdentitySelect.vue';
import { posterFor } from '@/lib/poster';
import type { Draft, IdentityOption, PostCard } from '@/types/forums';

const props = defineProps<{
    threadId: number;
    identities: IdentityOption[];
    defaultIdentity: string;
    allowsNsfw: boolean;
    draft?: Draft | null;
}>();

const form = useForm({
    message: props.draft?.message ?? '',
    identity:
        props.draft?.identity &&
        props.identities.some((o) => o.value === props.draft?.identity)
            ? props.draft.identity
            : props.defaultIdentity,
    nsfw: false,
});

function submit(): void {
    form.post(`/forums/t/${props.threadId}/reply`, {
        onSuccess: () => {
            form.message = '';
            form.nsfw = false;
        },
    });
}

const poster = computed(() => posterFor(props.identities, form.identity));

/**
 * Adds a quote of a post at the end of the reply, MyBB style.
 */
async function insertQuote(post: PostCard): Promise<void> {
    const name = post.author.name.replace(/'/g, '’');
    const body = post.source ?? '';
    const quote = `[quote='${name}' pid='${post.id}']${body}[/quote]\n`;
    form.message = form.message
        ? `${form.message.trimEnd()}\n\n${quote}`
        : quote;

    await nextTick();
    document.getElementById('reply-message')?.focus();
}

defineExpose({ insertQuote });
</script>

<template>
    <section
        aria-label="Reply"
        class="flex flex-col gap-3.5 rounded border border-line bg-surface p-4 sm:px-6 sm:py-5"
    >
        <h2
            class="m-0 font-display text-xl font-bold tracking-[0.04em] uppercase"
        >
            Reply
        </h2>
        <form class="flex flex-col gap-3.5" @submit.prevent="submit">
            <IdentitySelect
                id="reply-identity"
                v-model="form.identity"
                :options="identities"
                :error="form.errors.identity"
            />
            <PostEditor
                id="reply-message"
                v-model="form.message"
                label="Your reply"
                :rows="6"
                :draft-key="`thread:${threadId}`"
                :draft-identity="form.identity"
                :draft-saved-at="draft?.savedAt ?? null"
                :poster="poster"
                :error="form.errors.message"
            />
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
                    Mark this post NSFW
                </label>
                <span v-else />
                <button
                    type="submit"
                    :disabled="form.processing || !form.message.trim()"
                    class="min-h-11 rounded bg-action px-[22px] text-[15px] font-semibold text-white disabled:opacity-60"
                >
                    Post reply
                </button>
            </div>
        </form>
    </section>
</template>
