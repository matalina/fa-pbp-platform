<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import PageHead from '@/components/PageHead.vue';
import type { WikiCrumb, WikiRow } from '@/types/wiki';

/** A wiki category: its sub-categories and its pages. */
defineProps<{
    category: { name: string; description: string | null; url: string };
    crumbs: WikiCrumb[];
    children: { name: string; url: string; pages: number }[];
    pages: WikiRow[];
}>();
</script>

<template>
    <PageHead
        :title="category.name"
        :description="category.description ?? `Wiki pages in ${category.name}.`"
    />

    <div class="flex flex-col gap-6">
        <div class="flex flex-col gap-2 border-b-2 border-brand pb-4">
            <nav aria-label="Breadcrumb" class="text-[13px] text-subtle">
                <Link href="/wiki">Wiki</Link>
                <template v-for="c in crumbs" :key="c.url">
                    › <Link :href="c.url">{{ c.name }}</Link>
                </template>
            </nav>
            <h1 class="fa-heading m-0 text-[48px] leading-none">
                {{ category.name }}
            </h1>
            <p v-if="category.description" class="m-0 text-subtle">
                {{ category.description }}
            </p>
        </div>

        <ul
            v-if="children.length"
            class="m-0 flex list-none flex-wrap gap-2 p-0"
        >
            <li v-for="c in children" :key="c.url">
                <Link
                    :href="c.url"
                    class="inline-flex min-h-10 items-center gap-2 rounded bg-chip px-3 font-semibold text-ink no-underline"
                    >{{ c.name }}
                    <span class="text-[12px] text-subtle">{{
                        c.pages
                    }}</span></Link
                >
            </li>
        </ul>

        <p v-if="pages.length === 0" class="m-0 text-subtle">
            No pages in this category yet.
        </p>
        <ul
            v-else
            class="m-0 grid list-none gap-3 p-0 sm:grid-cols-2 lg:grid-cols-3"
        >
            <li
                v-for="p in pages"
                :key="p.id"
                class="flex flex-col gap-1 rounded border border-line bg-surface p-4"
            >
                <Link :href="p.url" class="font-semibold">{{ p.title }}</Link>
                <p v-if="p.summary" class="m-0 text-[13px] text-subtle">
                    {{ p.summary }}
                </p>
            </li>
        </ul>
    </div>
</template>
