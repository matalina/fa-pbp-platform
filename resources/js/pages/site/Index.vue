<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import PageHead from '@/components/PageHead.vue';
import { useDates } from '@/composables/useDates';

/** Every main site page, for Site editors: open, edit or add one. */
defineProps<{
    pages: {
        id: number;
        title: string;
        slug: string;
        url: string;
        editUrl: string;
        section: string | null;
        isSystem: boolean;
        isDraft: boolean;
        updatedAt: string | null;
    }[];
}>();

const { formatDate } = useDates();
</script>

<template>
    <PageHead title="Site pages" noindex />

    <div class="flex flex-col gap-5">
        <div
            class="flex flex-wrap items-end justify-between gap-3 border-b-2 border-brand pb-4"
        >
            <div class="flex flex-col gap-2">
                <p class="fa-kicker m-0">Main site</p>
                <h1 class="fa-heading m-0 text-[40px] leading-none">
                    Site pages
                </h1>
                <p class="m-0 text-subtle">
                    Pages like the rules and how to join, written with the
                    wiki’s editor.
                </p>
            </div>
            <Link
                href="/pages/new"
                class="flex min-h-11 items-center rounded bg-action px-5 text-sm font-semibold text-white no-underline hover:text-white hover:brightness-90"
                >New page</Link
            >
        </div>

        <ul class="m-0 list-none rounded border border-line bg-surface p-0">
            <li
                v-for="p in pages"
                :key="p.id"
                class="flex flex-wrap items-baseline gap-x-4 gap-y-1 border-t border-line px-4 py-3 first:border-t-0"
            >
                <Link :href="p.url" class="font-semibold">{{ p.title }}</Link>
                <span class="font-mono text-xs text-subtle">{{ p.url }}</span>
                <span v-if="p.section" class="text-[13px] text-subtle"
                    >In {{ p.section }}</span
                >
                <span v-if="p.isDraft" class="text-[13px] text-amber-ink"
                    >Draft</span
                >
                <span
                    class="ml-auto flex items-baseline gap-4 text-[13px] text-subtle"
                >
                    <span v-if="p.updatedAt">{{
                        formatDate(p.updatedAt)
                    }}</span>
                    <Link :href="p.editUrl" class="font-semibold"
                        >Edit<span class="sr-only"> {{ p.title }}</span></Link
                    >
                </span>
            </li>
        </ul>
    </div>
</template>
