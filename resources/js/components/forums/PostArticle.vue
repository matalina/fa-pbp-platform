<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import PostEditor from '@/components/editor/PostEditor.vue';
import IdentitySelect from '@/components/forums/IdentitySelect.vue';
import { useDates } from '@/composables/useDates';
import type { IdentityOption, PostCard } from '@/types/forums';

const props = defineProps<{
    post: PostCard;
    subject: string;
    ownIdentities: IdentityOption[];
}>();

const emit = defineEmits<{ quote: [post: PostCard] }>();

const { format, relative } = useDates();

const editing = ref(false);
const changing = ref(false);

const edit = useForm({
    message: props.post.source ?? '',
    subject: props.subject,
});

const identity = useForm({ identity: props.post.identity });

function saveEdit(): void {
    edit.transform((data) =>
        props.post.isFirst ? data : { message: data.message },
    ).patch(`/forums/p/${props.post.id}`, {
        preserveScroll: true,
        onSuccess: () => (editing.value = false),
    });
}

function saveIdentity(): void {
    identity.patch(`/forums/p/${props.post.id}/identity`, {
        preserveScroll: true,
        onSuccess: () => (changing.value = false),
    });
}

function toggleNsfw(): void {
    router.patch(
        `/forums/p/${props.post.id}/nsfw`,
        { nsfw: !props.post.isNsfw },
        { preserveScroll: true },
    );
}

function cancelEdit(): void {
    edit.reset();
    edit.clearErrors();
    editing.value = false;
}

const action =
    'min-h-10 rounded border-0 bg-transparent px-3 text-[13px] font-semibold text-link hover:text-link-hover';
</script>

<template>
    <article
        :id="`pid${post.id}`"
        :aria-label="`Post ${post.number} by ${post.author.name}`"
        class="flex scroll-mt-4 flex-wrap overflow-hidden rounded border border-line bg-surface"
    >
        <!-- Wide screens: the author panel on the left. -->
        <aside
            class="hidden max-w-full flex-[1_1_200px] flex-col gap-2 border-r border-line bg-chip/40 p-5 sm:flex"
        >
            <img
                v-if="post.author.avatar"
                :src="post.author.avatar"
                alt=""
                width="160"
                height="240"
                class="aspect-[2/3] w-full max-w-40 rounded bg-chip object-contain"
                loading="lazy"
            />
            <div
                v-else
                aria-hidden="true"
                :class="[
                    'flex aspect-[2/3] w-full max-w-40 items-center justify-center rounded font-display text-[34px] font-bold',
                    post.author.kind === 'character'
                        ? 'bg-brand text-white'
                        : 'bg-chip text-ink',
                ]"
            >
                {{ post.author.initials }}
            </div>
            <a
                v-if="post.author.url"
                :href="post.author.url"
                class="font-display text-[22px] font-bold tracking-[0.02em] break-words text-ink uppercase no-underline hover:text-link"
                >{{ post.author.name }}</a
            >
            <span
                v-else
                class="font-display text-[22px] font-bold tracking-[0.02em] break-words uppercase"
                >{{ post.author.name }}</span
            >
            <span class="text-xs text-subtle">{{ post.author.subtitle }}</span>
            <span v-if="post.postedBy" class="text-xs text-subtle"
                >Posted by {{ post.postedBy }}</span
            >
        </aside>

        <div
            class="flex min-w-0 flex-[999_1_480px] flex-col gap-3.5 p-3 sm:px-6 sm:py-5"
        >
            <!-- Phones: a compact author line. -->
            <div class="flex items-center gap-2.5 sm:hidden">
                <img
                    v-if="post.author.avatar"
                    :src="post.author.avatar"
                    alt=""
                    width="40"
                    height="60"
                    class="aspect-[2/3] w-10 flex-none rounded bg-chip object-contain"
                    loading="lazy"
                />
                <div
                    v-else
                    aria-hidden="true"
                    :class="[
                        'flex aspect-[2/3] w-10 flex-none items-center justify-center rounded font-display text-[15px] font-bold',
                        post.author.kind === 'character'
                            ? 'bg-brand text-white'
                            : 'bg-chip text-ink',
                    ]"
                >
                    {{ post.author.initials }}
                </div>
                <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                    <a
                        v-if="post.author.url"
                        :href="post.author.url"
                        class="truncate text-[15px] font-semibold text-ink no-underline"
                        >{{ post.author.name }}</a
                    >
                    <span v-else class="truncate text-[15px] font-semibold">{{
                        post.author.name
                    }}</span>
                    <span class="text-xs text-subtle"
                        >{{ post.author.subtitle }} ·
                        {{ relative(post.createdAt) }}</span
                    >
                </div>
            </div>

            <div
                class="hidden flex-wrap justify-between gap-2 text-[13px] text-subtle sm:flex"
            >
                <a
                    :href="post.url"
                    class="font-mono text-subtle no-underline hover:text-link"
                    >{{ format(post.createdAt) }}</a
                >
                <span class="flex items-center gap-2">
                    <span
                        v-if="post.isNsfw"
                        class="rounded-xs bg-amber-bg px-1.5 py-px text-[11px] font-bold tracking-[0.08em] text-amber-ink"
                        >NSFW</span
                    >
                    <a :href="post.url" class="no-underline"
                        >#{{ post.number }}</a
                    >
                </span>
            </div>

            <form
                v-if="editing"
                class="flex flex-col gap-3"
                @submit.prevent="saveEdit"
            >
                <div v-if="post.isFirst" class="flex flex-col gap-1.5">
                    <label
                        :for="`subject-${post.id}`"
                        class="text-[13px] font-semibold text-subtle"
                        >Thread title</label
                    >
                    <input
                        :id="`subject-${post.id}`"
                        v-model="edit.subject"
                        maxlength="120"
                        class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                    />
                    <p
                        v-if="edit.errors.subject"
                        class="text-sm text-destructive"
                    >
                        {{ edit.errors.subject }}
                    </p>
                </div>
                <PostEditor
                    :id="`edit-${post.id}`"
                    v-model="edit.message"
                    label="Edit your post"
                    :flavour="post.format"
                    :draft-key="`post:${post.id}`"
                    :poster="{ name: post.author.name, colours: null }"
                    :error="edit.errors.message"
                />
                <div class="flex gap-2">
                    <button
                        type="submit"
                        :disabled="edit.processing"
                        class="min-h-11 rounded bg-action px-5 font-semibold text-white"
                    >
                        Save
                    </button>
                    <button type="button" :class="action" @click="cancelEdit">
                        Cancel
                    </button>
                </div>
            </form>

            <!-- eslint-disable-next-line vue/no-v-html -- rendered and cleaned on the server -->
            <div
                v-else
                class="fa-post text-[17px] leading-[1.7]"
                v-html="post.html"
            />

            <p
                v-if="post.editedAt && !editing"
                class="m-0 text-xs text-subtle italic"
            >
                Edited {{ format(post.editedAt) }}
            </p>

            <section
                v-if="post.attachments.length && !editing"
                aria-label="Attached files"
                class="flex flex-col gap-2 rounded border border-line p-3"
            >
                <h3 class="m-0 font-sans text-[13px] font-semibold text-subtle">
                    Attached files
                </h3>
                <div class="flex flex-wrap gap-3">
                    <template v-for="file in post.attachments" :key="file.id">
                        <a v-if="file.isImage" :href="file.url" class="block">
                            <img
                                :src="file.url"
                                :alt="file.name"
                                class="max-h-40 max-w-full rounded"
                                loading="lazy"
                            />
                        </a>
                        <a
                            v-else
                            :href="file.pageUrl"
                            class="text-sm font-semibold"
                            >{{ file.name }}
                            <span class="font-normal text-subtle"
                                >({{ file.size }})</span
                            ></a
                        >
                    </template>
                </div>
            </section>

            <!-- eslint-disable-next-line vue/no-v-html -- rendered and cleaned on the server -->
            <div
                v-if="post.signatureHtml"
                class="fa-post fa-signature border-t border-line pt-3 text-[13px] text-subtle"
                v-html="post.signatureHtml"
            />

            <form
                v-if="changing"
                class="flex flex-wrap items-end gap-2 rounded border border-line p-3"
                @submit.prevent="saveIdentity"
            >
                <IdentitySelect
                    :id="`identity-${post.id}`"
                    v-model="identity.identity"
                    :options="ownIdentities"
                    label="Show this post as"
                    :error="identity.errors.identity"
                />
                <button
                    type="submit"
                    :disabled="identity.processing"
                    class="min-h-11 rounded bg-action px-4 font-semibold text-white"
                >
                    Change
                </button>
                <button type="button" :class="action" @click="changing = false">
                    Cancel
                </button>
            </form>

            <div class="flex flex-wrap gap-1">
                <button
                    type="button"
                    :class="action"
                    @click="emit('quote', post)"
                >
                    Quote
                </button>
                <button
                    v-if="post.canEdit && !editing"
                    type="button"
                    :class="action"
                    @click="editing = true"
                >
                    Edit
                </button>
                <button
                    v-if="post.canChangeIdentity && !changing"
                    type="button"
                    :class="action"
                    @click="changing = true"
                >
                    Change who posted this
                </button>
                <button
                    v-if="post.canToggleNsfw"
                    type="button"
                    :class="action"
                    @click="toggleNsfw"
                >
                    {{ post.isNsfw ? 'Unmark NSFW' : 'Mark NSFW' }}
                </button>
            </div>
        </div>
    </article>
</template>
