<script setup lang="ts">
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import PostEditor from '@/components/editor/PostEditor.vue';
import IdentitySelect from '@/components/forums/IdentitySelect.vue';
import { useDates } from '@/composables/useDates';
import type { AuthorCard, IdentityOption } from '@/types/forums';

/**
 * Comments under a character's page or a wiki page: anyone reads them,
 * members write them (BBCode or Markdown, like posts) as their account
 * or one of their characters.
 */
export type CommentList = {
    target: string;
    items: {
        id: number;
        author: AuthorCard;
        html: string;
        source: string;
        identity: string;
        createdAt: string | null;
        editedAt: string | null;
        canEdit: boolean;
        canDelete: boolean;
    }[];
    canComment: boolean;
    identities: IdentityOption[];
};

const props = defineProps<{ comments: CommentList }>();

const { format } = useDates();
const page = usePage<{ auth: { user: unknown | null } }>();

const form = useForm({
    target: props.comments.target,
    message: '',
    identity: props.comments.identities[0]?.value ?? 'account',
});

function send(): void {
    form.post('/comments', {
        preserveScroll: true,
        onSuccess: () => form.reset('message'),
    });
}

const editing = ref<number | null>(null);
const edit = useForm({ message: '' });

function startEdit(id: number, source: string): void {
    editing.value = id;
    edit.message = source;
}

function saveEdit(id: number): void {
    edit.put(`/comments/${id}`, {
        preserveScroll: true,
        onSuccess: () => (editing.value = null),
    });
}

function remove(id: number): void {
    if (window.confirm('Delete this comment?')) {
        router.delete(`/comments/${id}`, { preserveScroll: true });
    }
}

const small =
    'min-h-9 rounded px-2 text-[13px] font-semibold text-link hover:text-link-hover';
</script>

<template>
    <section aria-labelledby="comments-heading" class="flex flex-col gap-3">
        <h2 id="comments-heading" class="fa-heading m-0 text-[28px]">
            Comments ({{ comments.items.length }})
        </h2>
        <ol
            v-if="comments.items.length"
            class="m-0 flex list-none flex-col gap-3 p-0"
        >
            <li
                v-for="c in comments.items"
                :id="`comment-${c.id}`"
                :key="c.id"
                class="flex gap-3 rounded border border-line bg-surface p-4"
            >
                <img
                    v-if="c.author.avatar"
                    :src="c.author.avatar"
                    alt=""
                    width="48"
                    height="72"
                    class="aspect-[2/3] w-12 flex-none self-start rounded bg-chip object-contain"
                    loading="lazy"
                />
                <span
                    v-else
                    aria-hidden="true"
                    class="flex aspect-[2/3] w-12 flex-none items-center justify-center self-start rounded bg-chip font-display font-bold text-subtle"
                    >{{ c.author.initials }}</span
                >
                <div class="flex min-w-0 flex-1 flex-col gap-1.5">
                    <div class="flex flex-wrap items-baseline gap-x-2">
                        <Link
                            v-if="c.author.url"
                            :href="c.author.url"
                            class="font-semibold"
                            >{{ c.author.name }}</Link
                        >
                        <span v-else class="font-semibold">{{
                            c.author.name
                        }}</span>
                        <span class="text-[12px] text-subtle"
                            >{{ format(c.createdAt)
                            }}<template v-if="c.editedAt">
                                · edited</template
                            ></span
                        >
                    </div>
                    <form
                        v-if="editing === c.id"
                        class="flex flex-col gap-2"
                        @submit.prevent="saveEdit(c.id)"
                    >
                        <PostEditor
                            :id="`comment-edit-${c.id}`"
                            v-model="edit.message"
                            label="Edit comment"
                            :rows="4"
                            :error="edit.errors.message"
                        />
                        <div class="flex gap-2">
                            <button
                                type="submit"
                                class="min-h-10 rounded bg-action px-3 text-sm font-semibold text-white"
                            >
                                Save
                            </button>
                            <button
                                type="button"
                                :class="small"
                                @click="editing = null"
                            >
                                Cancel
                            </button>
                        </div>
                    </form>
                    <!-- eslint-disable-next-line vue/no-v-html -- rendered and cleaned on the server -->
                    <div v-else class="fa-post text-[15px]" v-html="c.html" />
                    <div
                        v-if="(c.canEdit || c.canDelete) && editing !== c.id"
                        class="flex gap-1"
                    >
                        <button
                            v-if="c.canEdit"
                            type="button"
                            :class="small"
                            @click="startEdit(c.id, c.source)"
                        >
                            Edit
                        </button>
                        <button
                            v-if="c.canDelete"
                            type="button"
                            :class="small"
                            @click="remove(c.id)"
                        >
                            Delete
                        </button>
                    </div>
                </div>
            </li>
        </ol>
        <p v-else class="m-0 text-subtle">No comments yet.</p>

        <form
            v-if="comments.canComment"
            class="flex flex-col gap-3 rounded border border-line bg-surface p-4"
            @submit.prevent="send"
        >
            <IdentitySelect
                id="comment-identity"
                v-model="form.identity"
                :options="comments.identities"
                label="Commenting as"
                :error="form.errors.identity"
            />
            <PostEditor
                id="comment-new"
                v-model="form.message"
                label="Your comment"
                :rows="4"
                :error="form.errors.message"
            />
            <button
                type="submit"
                :disabled="form.processing || !form.message.trim()"
                class="min-h-11 self-start rounded bg-action px-4 text-sm font-semibold text-white disabled:opacity-60"
            >
                Comment
            </button>
        </form>
        <p
            v-else-if="!page.props.auth.user"
            class="m-0 text-[13px] text-subtle"
        >
            <Link href="/login">Log in</Link> to comment.
        </p>
    </section>
</template>
