<script setup lang="ts">
import Breadcrumb from '@/components/forums/Breadcrumb.vue';
import ForumActions from '@/components/forums/ForumActions.vue';
import ForumHead from '@/components/forums/ForumHead.vue';
import PageLinks from '@/components/forums/PageLinks.vue';
import ThreadRowItem from '@/components/forums/ThreadRowItem.vue';
import { useDates } from '@/composables/useDates';
import type { Pagination, ThreadRow } from '@/types/forums';

defineProps<{
    view: 'new' | 'today';
    title: string;
    description: string;
    since: string;
    threads: ThreadRow[];
    pagination: Pagination;
}>();

const { format } = useDates();
</script>

<template>
    <ForumHead :title="title" />

    <div class="flex flex-col gap-6">
        <Breadcrumb :crumbs="[]" :current="title" />

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex flex-col gap-2">
                <h1
                    class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]"
                >
                    {{ title }}
                </h1>
                <p class="m-0 text-sm text-subtle">
                    {{ description }}
                    <template v-if="view === 'new'"
                        >Since {{ format(since) }}.</template
                    >
                </p>
            </div>
            <ForumActions />
        </div>

        <section
            aria-label="Threads"
            class="overflow-hidden rounded border border-line bg-surface"
        >
            <ThreadRowItem
                v-for="thread in threads"
                :key="thread.id"
                :thread="thread"
                class="first:border-t-0"
            />
            <p v-if="threads.length === 0" class="m-0 px-5 py-4 text-subtle">
                Nothing new.
            </p>
        </section>

        <PageLinks :pagination="pagination" />
    </div>
</template>
