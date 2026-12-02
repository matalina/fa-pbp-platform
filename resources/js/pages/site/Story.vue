<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import PageLinks from '@/components/forums/PageLinks.vue';
import PageHead from '@/components/PageHead.vue';
import ThreadSummary from '@/components/story/ThreadSummary.vue';
import { useDates } from '@/composables/useDates';
import type { SummaryEvent } from '@/types/characters';
import type { Pagination } from '@/types/forums';

defineProps<{
    threads: {
        id: number;
        subject: string;
        url: string;
        forum: { name: string; url: string } | null;
        startedAt: string | null;
        lastAt: string | null;
        posts: number;
        summary: SummaryEvent[] | null;
        people: { name: string; url: string | null }[];
    }[];
    order: 'forward' | 'reverse';
    pagination: Pagination;
}>();

const { format } = useDates();
</script>

<template>
    <PageHead
        title="The Story"
        description="Every in-character thread of The First Age, in the order it began."
    />

    <div class="flex flex-col gap-6">
        <div>
            <p class="fa-kicker">Our game stories</p>
            <h1 class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]">
                The Story
            </h1>
            <p class="mt-2 max-w-[70ch] text-subtle">
                Every in-character thread, in the order it began.
                <Link
                    :href="
                        order === 'forward' ? '/story?order=reverse' : '/story'
                    "
                    >{{
                        order === 'forward' ? 'Newest first' : 'Oldest first'
                    }}</Link
                >
            </p>
        </div>

        <p
            v-if="threads.length === 0"
            class="m-0 rounded border border-line bg-surface p-5 text-subtle"
        >
            No threads yet.
        </p>
        <ol
            v-else
            class="m-0 list-none rounded border border-line bg-surface p-0"
        >
            <li
                v-for="t in threads"
                :key="t.id"
                class="flex flex-col gap-0.5 border-t border-line px-4 py-3 first:border-t-0"
            >
                <Link :href="t.url" class="font-semibold">{{ t.subject }}</Link>
                <p class="m-0 text-[13px] text-subtle">
                    <template v-if="t.forum"
                        ><Link :href="t.forum.url">{{ t.forum.name }}</Link> ·
                    </template>
                    began {{ format(t.startedAt) }}
                    <template v-if="t.lastAt">
                        · last post {{ format(t.lastAt) }}</template
                    >
                    · {{ t.posts }} {{ t.posts === 1 ? 'post' : 'posts' }}
                </p>
                <p v-if="t.people.length" class="m-0 text-[13px]">
                    <span class="text-subtle">Characters: </span>
                    <template v-for="(p, i) in t.people" :key="i"
                        ><Link v-if="p.url" :href="p.url">{{ p.name }}</Link
                        ><template v-else>{{ p.name }}</template
                        ><template v-if="i < t.people.length - 1"
                            >,
                        </template></template
                    >
                </p>
                <ThreadSummary
                    v-if="t.summary?.length"
                    :events="t.summary"
                    :subject="t.subject"
                />
            </li>
        </ol>

        <PageLinks :pagination="pagination" label="Pages of the story" />
    </div>
</template>
