<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Comments from '@/components/Comments.vue';
import type { CommentList } from '@/components/Comments.vue';
import PageHead from '@/components/PageHead.vue';
import { useDates } from '@/composables/useDates';
import type { WikiPageView } from '@/types/wiki';

/**
 * A wiki page: public and indexed. A cover image as the first block is
 * the hero; Quick facts sit beside the text with "On this page" and
 * related pages.
 */
defineProps<{
    page: WikiPageView;
    related: { title: string; url: string }[];
    canEdit: boolean;
    comments: CommentList;
}>();

const { formatDate } = useDates();

const aside =
    'm-0 font-display text-[15px] font-semibold tracking-[0.14em] text-subtle uppercase';
</script>

<template>
    <PageHead :title="page.title" :description="page.description" />

    <div class="flex flex-col">
        <section
            v-if="page.cover"
            class="relative flex min-h-[300px] items-end overflow-hidden rounded bg-[#0b0c0e] bg-cover sm:min-h-[380px]"
            :style="{
                backgroundImage: `url(${page.cover.src})`,
                backgroundPosition: page.cover.position ?? 'center 40%',
            }"
        >
            <div
                aria-hidden="true"
                class="absolute inset-0 bg-[linear-gradient(180deg,rgba(10,11,13,0.1)_30%,rgba(10,11,13,0.88))]"
            />
            <div
                class="relative flex w-full flex-col gap-2.5 px-5 pb-8 text-white sm:px-8"
            >
                <nav aria-label="Breadcrumb" class="text-[13px] text-white/80">
                    <Link href="/wiki" class="text-[#FFB089]">Wiki</Link>
                    <template v-for="c in page.crumbs" :key="c.url">
                        ›
                        <Link :href="c.url" class="text-[#FFB089]">{{
                            c.name
                        }}</Link>
                    </template>
                </nav>
                <h1
                    class="fa-heading m-0 text-[44px] leading-[0.95] sm:text-[72px]"
                >
                    {{ page.title }}
                </h1>
                <p
                    v-if="page.summary"
                    class="m-0 max-w-[720px] text-[19px] leading-normal text-white/90"
                >
                    {{ page.summary }}
                </p>
            </div>
        </section>
    </div>

    <div class="flex w-full flex-wrap items-start gap-10 pt-7">
        <article
            class="flex max-w-[780px] min-w-0 flex-[999_1_560px] flex-col gap-4"
        >
            <div
                v-if="!page.cover"
                class="flex flex-col gap-2.5 border-b-2 border-brand pb-4"
            >
                <nav aria-label="Breadcrumb" class="text-[13px] text-subtle">
                    <Link href="/wiki">Wiki</Link>
                    <template v-for="c in page.crumbs" :key="c.url">
                        › <Link :href="c.url">{{ c.name }}</Link>
                    </template>
                </nav>
                <div class="flex flex-wrap items-end gap-5">
                    <img
                        v-if="page.avatar"
                        :src="page.avatar"
                        :alt="`${page.title}’s avatar`"
                        class="aspect-[2/3] w-24 rounded bg-chip object-contain"
                    />
                    <h1
                        class="fa-heading m-0 text-[40px] leading-none sm:text-[56px]"
                    >
                        {{ page.title }}
                    </h1>
                </div>
                <p
                    v-if="page.summary"
                    class="m-0 text-lg leading-relaxed text-subtle"
                >
                    {{ page.summary }}
                </p>
            </div>

            <p
                v-if="page.isDraft"
                role="status"
                class="m-0 rounded border border-line bg-amber-bg p-3 text-amber-ink"
            >
                This page is a draft: only Wiki editors can see it.
            </p>
            <p
                v-if="page.isPastLife"
                class="m-0 rounded border border-line bg-surface px-4 py-3 text-[15px]"
            >
                A past life
                <template v-if="page.pastLifeOf">
                    of
                    <Link :href="page.pastLifeOf.url" class="font-semibold">{{
                        page.pastLifeOf.name
                    }}</Link></template
                >.
            </p>

            <div
                class="flex flex-wrap items-center gap-x-4 gap-y-2 text-[13px] text-subtle"
            >
                <span v-if="page.updatedAt"
                    >Last edited {{ formatDate(page.updatedAt) }}</span
                >
                <Link
                    :href="`${page.url}/history`"
                    class="font-semibold no-underline"
                    >View history</Link
                >
                <Link
                    v-if="canEdit"
                    :href="`${page.url}/edit`"
                    class="font-semibold no-underline"
                    >Edit page</Link
                >
            </div>

            <!-- eslint-disable-next-line vue/no-v-html -- cleaned and rendered on the server -->
            <div class="fa-wiki" v-html="page.html" />

            <Comments :comments="comments" class="mt-8" />
        </article>

        <aside class="sticky top-4 flex flex-[1_1_300px] flex-col gap-5">
            <section
                v-if="page.facts"
                :aria-label="page.facts.title ?? 'Quick facts'"
                class="overflow-hidden rounded border border-t-4 border-line border-t-brand bg-surface"
            >
                <img
                    v-if="page.facts.image"
                    :src="page.facts.image"
                    alt=""
                    class="w-full"
                />
                <p
                    class="m-0 px-4 pt-3.5 pb-2 font-display text-[22px] font-bold tracking-[0.04em] uppercase"
                >
                    {{ page.facts.title ?? page.title }}
                </p>
                <dl class="wiki-facts-list px-4 pb-3.5 text-sm">
                    <template v-for="(row, i) in page.facts.rows" :key="i">
                        <dt>{{ row.label }}</dt>
                        <dd>{{ row.value }}</dd>
                    </template>
                </dl>
            </section>

            <nav
                v-if="page.toc.length > 1"
                aria-label="On this page"
                class="flex flex-col gap-1 rounded border border-line px-4 py-3.5"
            >
                <h2 :class="[aside, 'mb-1.5']">On this page</h2>
                <a
                    v-for="item in page.toc"
                    :key="item.id"
                    :href="`#${item.id}`"
                    class="flex min-h-8 items-center text-sm font-medium no-underline"
                    >{{ item.text }}</a
                >
            </nav>

            <section
                v-if="related.length"
                aria-label="Related pages"
                class="flex flex-col gap-2"
            >
                <h2 :class="aside">Related</h2>
                <div class="flex flex-wrap gap-1.5">
                    <Link
                        v-for="r in related"
                        :key="r.url"
                        :href="r.url"
                        class="rounded bg-chip px-2.5 py-1.5 text-[13px] font-semibold text-ink no-underline"
                        >{{ r.title }}</Link
                    >
                </div>
            </section>

            <p
                v-if="page.categories.length"
                class="m-0 text-xs leading-normal text-subtle"
            >
                {{ page.categories.length > 1 ? 'Categories' : 'Category' }}:
                <template v-for="(c, i) in page.categories" :key="c.url">
                    <template v-if="i">, </template>
                    <Link :href="c.url">{{ c.name }}</Link>
                </template>
            </p>
        </aside>
    </div>
</template>
