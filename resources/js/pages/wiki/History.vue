<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import PageHead from '@/components/PageHead.vue';
import { useDates } from '@/composables/useDates';
import type { Revision } from '@/types/wiki';

/** Who changed a page, when and why; open any version to look or bring it back. */
defineProps<{
    page: { title: string; url: string; historyUrl: string };
    revisions: Revision[];
    canRestore: boolean;
}>();

const { format } = useDates();
</script>

<template>
    <PageHead :title="`History of ${page.title}`" noindex />

    <div class="flex flex-col gap-5">
        <div class="flex flex-col gap-2 border-b-2 border-brand pb-4">
            <nav aria-label="Breadcrumb" class="text-[13px] text-subtle">
                <Link :href="page.url">{{ page.title }}</Link> › History
            </nav>
            <h1 class="fa-heading m-0 text-[40px] leading-none">History</h1>
        </div>
        <p v-if="revisions.length === 0" class="m-0 text-subtle">
            No saved versions yet.
        </p>
        <ol
            v-else
            class="m-0 list-none rounded border border-line bg-surface p-0"
        >
            <li
                v-for="(r, i) in revisions"
                :key="r.id"
                class="flex flex-wrap items-baseline gap-x-4 gap-y-1 border-t border-line px-4 py-3 first:border-t-0"
            >
                <Link
                    :href="`${page.historyUrl}/${r.id}`"
                    class="font-semibold"
                    >{{ format(r.at) }}</Link
                >
                <span>
                    <Link v-if="r.byUrl" :href="r.byUrl">{{ r.by }}</Link>
                    <template v-else>{{ r.by }}</template>
                </span>
                <span v-if="r.summary" class="text-subtle">{{
                    r.summary
                }}</span>
                <span class="text-[12px] text-subtle"
                    >{{ r.size.toLocaleString() }} characters<template
                        v-if="i === 0"
                    >
                        · current</template
                    ></span
                >
            </li>
        </ol>
    </div>
</template>
