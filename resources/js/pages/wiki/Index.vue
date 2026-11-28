<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import PageHead from '@/components/PageHead.vue';
import { useDates } from '@/composables/useDates';
import type { WikiCategoryNode, WikiRow } from '@/types/wiki';

/**
 * The wiki's front page: every category, the latest changes and, for
 * Wiki editors, new pages from a template and pages still in draft.
 */
defineProps<{
    categories: WikiCategoryNode[];
    recent: WikiRow[];
    total: number;
    canEdit: boolean;
    templates: { key: string; label: string; description: string }[];
    drafts: WikiRow[];
}>();

const { formatDate } = useDates();

const heading =
    'm-0 font-display text-lg font-semibold tracking-[0.12em] text-subtle uppercase';
</script>

<template>
    <PageHead
        title="Wiki"
        description="The First Age wiki: the setting, its people, places, powers and past Ages."
    />

    <div class="flex flex-col gap-8">
        <header
            class="flex flex-wrap items-end justify-between gap-4 border-b-2 border-brand pb-4"
        >
            <div class="flex flex-col gap-2">
                <span class="fa-kicker">The First Age</span>
                <h1 class="fa-heading m-0 text-[48px] leading-none">Wiki</h1>
                <p class="m-0 text-subtle">
                    {{ total.toLocaleString() }} pages ·
                    <Link href="/wiki/all">every page A to Z</Link>
                </p>
            </div>
            <form
                action="/search"
                method="get"
                class="flex gap-2"
                role="search"
            >
                <input type="hidden" name="area" value="wiki" />
                <label for="wiki-search" class="sr-only">Search the wiki</label>
                <input
                    id="wiki-search"
                    name="q"
                    type="search"
                    placeholder="Search the wiki"
                    class="min-h-11 w-[min(320px,60vw)] rounded border border-line bg-ground px-3 text-[15px] text-ink"
                />
                <button
                    type="submit"
                    class="min-h-11 rounded bg-action px-4 text-sm font-semibold text-white"
                >
                    Search
                </button>
            </form>
        </header>

        <section
            v-if="canEdit"
            aria-labelledby="new-page"
            class="flex flex-col gap-3 rounded border border-line bg-surface p-5"
        >
            <h2 id="new-page" :class="heading">Start a page</h2>
            <ul
                class="m-0 grid list-none gap-2 p-0 sm:grid-cols-2 lg:grid-cols-4"
            >
                <li v-for="t in templates" :key="t.key">
                    <Link
                        :href="`/wiki/new?template=${t.key}`"
                        class="flex h-full flex-col gap-1 rounded border border-line bg-ground p-3 no-underline hover:border-brand"
                    >
                        <span class="font-semibold text-ink">{{
                            t.label
                        }}</span>
                        <span class="text-[13px] text-subtle">{{
                            t.description
                        }}</span>
                    </Link>
                </li>
            </ul>
            <p class="m-0 text-[13px] text-subtle">
                Templates only suggest blocks: change or remove anything.
                <Link href="/wiki/categories">Manage categories</Link>
            </p>
        </section>

        <div class="flex flex-wrap items-start gap-8">
            <section
                aria-labelledby="categories"
                class="flex min-w-0 flex-[999_1_560px] flex-col gap-3"
            >
                <h2 id="categories" :class="heading">Categories</h2>
                <ul class="m-0 grid list-none gap-3 p-0 md:grid-cols-2">
                    <li
                        v-for="c in categories"
                        :key="c.id"
                        class="flex flex-col gap-2 rounded border border-line bg-surface p-4"
                    >
                        <Link
                            :href="c.url"
                            class="font-display text-[22px] font-bold tracking-[0.03em] uppercase no-underline"
                            >{{ c.name }}</Link
                        >
                        <span class="text-[13px] text-subtle"
                            >{{ c.pages }} pages</span
                        >
                        <ul
                            v-if="c.children.length"
                            class="m-0 flex list-none flex-wrap gap-1.5 p-0"
                        >
                            <li v-for="child in c.children" :key="child.id">
                                <Link
                                    :href="child.url"
                                    class="inline-flex min-h-8 items-center rounded bg-chip px-2.5 text-[13px] font-semibold text-ink no-underline"
                                    >{{ child.name }}</Link
                                >
                            </li>
                        </ul>
                    </li>
                </ul>
            </section>

            <aside class="flex flex-[1_1_300px] flex-col gap-6">
                <section aria-labelledby="recent" class="flex flex-col gap-3">
                    <h2 id="recent" :class="heading">Recently changed</h2>
                    <ol
                        class="m-0 list-none rounded border border-line bg-surface p-0"
                    >
                        <li
                            v-for="p in recent"
                            :key="p.id"
                            class="flex flex-col border-t border-line px-4 py-2.5 first:border-t-0"
                        >
                            <Link :href="p.url" class="font-semibold">{{
                                p.title
                            }}</Link>
                            <span class="text-[12px] text-subtle">{{
                                formatDate(p.updatedAt)
                            }}</span>
                        </li>
                    </ol>
                </section>
                <section
                    v-if="drafts.length"
                    aria-labelledby="drafts"
                    class="flex flex-col gap-3"
                >
                    <h2 id="drafts" :class="heading">Drafts</h2>
                    <ul
                        class="m-0 list-none rounded border border-line bg-surface p-0"
                    >
                        <li
                            v-for="p in drafts"
                            :key="p.id"
                            class="border-t border-line px-4 py-2.5 first:border-t-0"
                        >
                            <Link :href="p.url">{{ p.title }}</Link>
                        </li>
                    </ul>
                </section>
            </aside>
        </div>
    </div>
</template>
