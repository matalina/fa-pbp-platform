<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import Breadcrumb from '@/components/forums/Breadcrumb.vue';
import ForumHead from '@/components/forums/ForumHead.vue';
import LiveReplies from '@/components/forums/LiveReplies.vue';
import NsfwNotice from '@/components/forums/NsfwNotice.vue';
import PageLinks from '@/components/forums/PageLinks.vue';
import PostArticle from '@/components/forums/PostArticle.vue';
import ReplyBox from '@/components/forums/ReplyBox.vue';
import StoryPanel from '@/components/forums/StoryPanel.vue';
import ThreadModeration from '@/components/forums/ThreadModeration.vue';
import { Bell, BellRegular, LockKeyhole } from '@/lib/icons';
import type {
    Crumb,
    Draft,
    ForumKind,
    HiddenPost,
    IdentityOption,
    Pagination,
    PostCard,
} from '@/types/forums';

const props = defineProps<{
    thread: {
        id: number;
        subject: string;
        url: string;
        kind: ForumKind;
        isClosed: boolean;
        isSticky: boolean;
        isNsfw: boolean;
        canToggleNsfw: boolean;
        readerSeesNsfw: boolean;
        startedBy: string;
        subscribed: boolean | null;
        isHidden: boolean;
        canReport: boolean;
        isComplete: boolean;
        isSceneClosed: boolean;
        canEditStory: boolean;
        links: {
            follows: {
                linkId: number;
                id: number;
                subject: string;
                url: string;
            }[];
            continuedIn: {
                linkId: number;
                id: number;
                subject: string;
                url: string;
            }[];
        };
    };
    moderation: { forums: { id: number; name: string }[] } | null;
    forum: { id: number; name: string; url: string };
    breadcrumb: Crumb[];
    posts: (PostCard | HiddenPost)[];
    pagination: Pagination;
    reply: {
        identities: IdentityOption[];
        default: string;
        draft: Draft | null;
        allowsNsfw: boolean;
    } | null;
    ownIdentities: IdentityOption[];
}>();

const replyBox = ref<InstanceType<typeof ReplyBox> | null>(null);

// Splitting: the moderator ticks the replies to move.
const splitting = ref(false);
const selected = ref<number[]>([]);

function select(id: number, on: boolean): void {
    selected.value = on
        ? [...new Set([...selected.value, id])]
        : selected.value.filter((p) => p !== id);
}

function toggleSubscription(): void {
    router.put(
        `/forums/t/${props.thread.id}/subscription`,
        { subscribed: !props.thread.subscribed },
        { preserveScroll: true },
    );
}

function toggleNsfw(): void {
    router.patch(
        `/forums/t/${props.thread.id}/nsfw`,
        { nsfw: !props.thread.isNsfw },
        { preserveScroll: true },
    );
}

function quote(post: PostCard): void {
    replyBox.value?.insertQuote(post);
}

const secondary =
    'flex min-h-11 items-center gap-2 rounded border border-line bg-surface px-[18px] text-sm font-semibold text-ink hover:bg-chip';
</script>

<template>
    <ForumHead :title="thread.subject" />

    <div class="flex flex-col gap-5">
        <Breadcrumb :crumbs="breadcrumb" />

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex min-w-0 flex-col gap-2">
                <h1
                    class="fa-heading m-0 text-[28px] leading-none break-words sm:text-[44px]"
                >
                    {{ thread.subject }}
                </h1>
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        class="rounded-xs bg-brand px-2 py-[3px] text-[11px] font-bold tracking-[0.08em] text-white"
                        >{{ thread.kind.toUpperCase() }}</span
                    >
                    <span
                        v-if="thread.isNsfw"
                        class="rounded-xs bg-amber-bg px-2 py-[3px] text-[11px] font-bold tracking-[0.08em] text-amber-ink"
                        >NSFW</span
                    >
                    <span class="text-[13px] text-subtle"
                        >Started by {{ thread.startedBy }}</span
                    >
                    <span
                        v-if="thread.isComplete"
                        class="rounded-xs bg-chip px-2 py-[3px] text-[11px] font-semibold text-ink"
                        >Complete</span
                    >
                    <span
                        v-if="thread.isSceneClosed"
                        class="rounded-xs bg-chip px-2 py-[3px] text-[11px] font-semibold text-subtle"
                        title="Not open to new characters joining"
                        >Closed to new characters</span
                    >
                    <span
                        v-if="thread.isClosed"
                        class="flex items-center gap-1 text-[13px] font-semibold text-subtle"
                        ><LockKeyhole class="size-3" /> Locked</span
                    >
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <button
                    v-if="thread.canToggleNsfw"
                    type="button"
                    :aria-pressed="thread.isNsfw ? 'true' : 'false'"
                    :class="secondary"
                    @click="toggleNsfw"
                >
                    {{ thread.isNsfw ? 'Thread is NSFW' : 'Mark thread NSFW' }}
                </button>
                <button
                    v-if="thread.subscribed !== null"
                    type="button"
                    :aria-pressed="thread.subscribed ? 'true' : 'false'"
                    :class="secondary"
                    @click="toggleSubscription"
                >
                    <Bell v-if="thread.subscribed" class="size-4" />
                    <BellRegular v-else class="size-4" />
                    {{ thread.subscribed ? 'Subscribed' : 'Subscribe' }}
                </button>
            </div>
        </div>

        <StoryPanel
            :thread-id="thread.id"
            :links="thread.links"
            :is-complete="thread.isComplete"
            :is-scene-closed="thread.isSceneClosed"
            :can-edit="thread.canEditStory"
        />

        <p
            v-if="thread.isHidden"
            role="status"
            class="m-0 rounded border border-dashed border-amber-ink/60 bg-amber-bg p-4 text-amber-ink"
        >
            This thread is hidden by a moderator: only moderators can see it.
        </p>

        <ThreadModeration
            v-if="moderation"
            v-model:splitting="splitting"
            :thread="thread"
            :forum-id="forum.id"
            :forums="moderation.forums"
            :selected="selected"
        />

        <PageLinks :pagination="pagination" label="Pages of this thread" />

        <template v-for="post in posts" :key="post.id">
            <NsfwNotice v-if="post.hidden" :id="`pid${post.id}`" />
            <PostArticle
                v-else
                :post="post"
                :subject="thread.subject"
                :own-identities="ownIdentities"
                :can-report="thread.canReport"
                :splitting="splitting"
                :selected="selected.includes(post.id)"
                @quote="quote"
                @select="select"
            />
        </template>

        <PageLinks :pagination="pagination" label="Pages of this thread" />

        <LiveReplies
            :thread-id="thread.id"
            :shown-ids="posts.map((post) => post.id)"
        />

        <ReplyBox
            v-if="reply"
            ref="replyBox"
            :thread-id="thread.id"
            :identities="reply.identities"
            :default-identity="reply.default"
            :draft="reply.draft"
            :allows-nsfw="reply.allowsNsfw"
        />
        <p
            v-else-if="thread.isClosed"
            class="m-0 rounded border border-line bg-surface p-5 text-subtle"
        >
            This thread is closed to new replies.
        </p>
    </div>
</template>
