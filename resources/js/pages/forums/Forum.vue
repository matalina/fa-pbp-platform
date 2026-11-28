<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Breadcrumb from '@/components/forums/Breadcrumb.vue';
import ForumActions from '@/components/forums/ForumActions.vue';
import ForumHead from '@/components/forums/ForumHead.vue';
import ForumSection from '@/components/forums/ForumSection.vue';
import PageLinks from '@/components/forums/PageLinks.vue';
import ThreadRowItem from '@/components/forums/ThreadRowItem.vue';
import type {
    Crumb,
    ForumKind,
    ForumRow,
    Pagination,
    ThreadRow,
} from '@/types/forums';

defineProps<{
    forum: {
        id: number;
        name: string;
        url: string;
        description: string | null;
        kind: ForumKind;
        isCategory: boolean;
        isOpen: boolean;
        canPost: boolean;
    };
    breadcrumb: Crumb[];
    subforums: ForumRow[];
    threads: ThreadRow[];
    pagination: Pagination;
    tag?: string | null;
}>();

// Thread tags filter.
const tags = [
    { key: null, label: 'All' },
    { key: 'open', label: 'Open' },
    { key: 'complete', label: 'Complete' },
    { key: 'closed', label: 'Closed' },
] as const;
</script>

<template>
    <ForumHead :title="forum.name" :description="forum.description" />

    <div class="flex flex-col gap-6">
        <Breadcrumb :crumbs="breadcrumb" :current="forum.name" />

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex flex-col gap-2">
                <h1
                    class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]"
                >
                    {{ forum.name }}
                </h1>
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        class="rounded-xs bg-brand px-2 py-[3px] text-[11px] font-bold tracking-[0.08em] text-white"
                        >{{ forum.kind.toUpperCase() }}</span
                    >
                    <span
                        v-if="forum.description"
                        class="text-sm text-subtle"
                        >{{ forum.description }}</span
                    >
                </div>
                <p
                    v-if="!forum.isOpen"
                    class="m-0 text-sm font-semibold text-subtle"
                >
                    This forum is closed to new posts.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <ForumActions
                    :mark-url="`/forums/${forum.id}/read`"
                    mark-label="Mark this forum read"
                />
                <Link
                    v-if="forum.canPost && !forum.isCategory"
                    :href="`/forums/${forum.id}/new`"
                    class="flex min-h-11 items-center rounded bg-action px-5 text-[15px] font-semibold text-white no-underline hover:text-white"
                    >New thread</Link
                >
            </div>
        </div>

        <ForumSection
            v-if="subforums.length"
            :title="forum.isCategory ? 'Forums' : 'Sub-forums'"
            :forums="subforums"
        />

        <nav
            v-if="!forum.isCategory"
            aria-label="Show threads"
            class="-mb-3 flex flex-wrap gap-1"
        >
            <Link
                v-for="option in tags"
                :key="option.label"
                :href="
                    option.key ? `${forum.url}?tag=${option.key}` : forum.url
                "
                class="inline-flex min-h-11 items-center rounded px-3 text-sm font-semibold no-underline"
                :class="
                    (tag ?? null) === option.key
                        ? 'bg-chip text-ink'
                        : 'text-link'
                "
                :aria-current="
                    (tag ?? null) === option.key ? 'page' : undefined
                "
                :title="
                    option.key === 'closed'
                        ? 'Not open to new characters joining'
                        : undefined
                "
                >{{ option.label }}</Link
            >
        </nav>

        <section
            v-if="!forum.isCategory"
            aria-label="Threads"
            class="overflow-hidden rounded border border-line bg-surface"
        >
            <div
                class="flex items-center justify-between gap-3 bg-brand px-4 py-3.5 text-white sm:px-5"
            >
                <h2
                    class="m-0 font-display text-[22px] font-bold tracking-[0.06em] uppercase"
                >
                    Threads
                </h2>
                <span class="font-mono text-xs">{{
                    pagination.total.toLocaleString('en-GB')
                }}</span>
            </div>
            <ThreadRowItem
                v-for="thread in threads"
                :key="thread.id"
                :thread="thread"
            />
            <p
                v-if="threads.length === 0"
                class="m-0 border-t border-line px-5 py-4 text-subtle"
            >
                No threads yet.
            </p>
        </section>

        <PageLinks :pagination="pagination" label="Thread pages" />
    </div>
</template>
