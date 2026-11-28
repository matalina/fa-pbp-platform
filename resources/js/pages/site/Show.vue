<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import PageHead from '@/components/PageHead.vue';
import CreditsList from '@/components/site/CreditsList.vue';
import { useDates } from '@/composables/useDates';
import type { SitePageView, SoftwareCredit } from '@/types/site';

/**
 * A main site page: public and indexed. A section page also lists the
 * pages filed under it; the Credits page adds the fonts, icons and
 * software the site is built with, below the staff's own thanks.
 */
defineProps<{
    page: SitePageView;
    isSection: boolean;
    sectionPages: {
        title: string;
        url: string;
        summary: string | null;
        isDraft: boolean;
    }[];
    software: SoftwareCredit[] | null;
    canEdit: boolean;
}>();

const { formatDate } = useDates();

const aside =
    'm-0 font-display text-[15px] font-semibold tracking-[0.14em] text-subtle uppercase';
</script>

<template>
    <PageHead
        :title="page.title"
        :description="page.description"
        :image="page.cover?.src ?? null"
    />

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
                <Link href="/" class="text-[#FFB089]">Home</Link>
                <template v-if="page.sectionUrl">
                    ›
                    <Link :href="page.sectionUrl" class="text-[#FFB089]">{{
                        page.sectionTitle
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

    <div
        class="flex w-full flex-wrap items-start gap-10"
        :class="page.cover ? 'pt-7' : ''"
    >
        <article
            class="flex max-w-[780px] min-w-0 flex-[999_1_560px] flex-col gap-4"
        >
            <div
                v-if="!page.cover"
                class="flex flex-col gap-2.5 border-b-2 border-brand pb-4"
            >
                <nav aria-label="Breadcrumb" class="text-[13px] text-subtle">
                    <Link href="/">Home</Link>
                    <template v-if="page.sectionUrl">
                        ›
                        <Link :href="page.sectionUrl">{{
                            page.sectionTitle
                        }}</Link>
                    </template>
                </nav>
                <h1
                    class="fa-heading m-0 text-[40px] leading-none sm:text-[56px]"
                >
                    {{ page.title }}
                </h1>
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
                This page is a draft: only Site editors can see it.
            </p>

            <div
                class="flex flex-wrap items-center gap-x-4 gap-y-2 text-[13px] text-subtle"
            >
                <span v-if="page.updatedAt"
                    >Last edited {{ formatDate(page.updatedAt) }}</span
                >
                <Link :href="page.historyUrl" class="font-semibold no-underline"
                    >View history</Link
                >
                <Link
                    v-if="canEdit"
                    :href="page.editUrl"
                    class="font-semibold no-underline"
                    >Edit page</Link
                >
                <Link
                    v-if="canEdit && isSection"
                    :href="`/pages/new?section=${page.slug}`"
                    class="font-semibold no-underline"
                    >Add a page here</Link
                >
            </div>

            <!-- eslint-disable-next-line vue/no-v-html -- cleaned and rendered on the server -->
            <div class="fa-wiki" v-html="page.html" />

            <section
                v-if="isSection && sectionPages.length"
                aria-labelledby="in-this-section"
                class="flex flex-col gap-3 pt-4"
            >
                <h2
                    id="in-this-section"
                    class="m-0 border-b-2 border-brand pb-2 font-display text-2xl font-bold tracking-[0.03em] uppercase"
                >
                    In this section
                </h2>
                <ul class="m-0 grid list-none gap-3 p-0 sm:grid-cols-2">
                    <li v-for="item in sectionPages" :key="item.url">
                        <Link
                            :href="item.url"
                            class="flex h-full flex-col gap-1.5 rounded border border-line bg-surface p-4 text-ink no-underline hover:bg-chip hover:text-ink"
                        >
                            <span
                                class="font-display text-xl font-semibold uppercase"
                                >{{ item.title
                                }}<span
                                    v-if="item.isDraft"
                                    class="ml-2 font-sans text-xs font-normal text-subtle normal-case"
                                    >(draft)</span
                                ></span
                            >
                            <span
                                v-if="item.summary"
                                class="text-sm leading-normal text-subtle"
                                >{{ item.summary }}</span
                            >
                        </Link>
                    </li>
                </ul>
            </section>

            <CreditsList v-if="software" :software="software" />
        </article>

        <aside
            v-if="page.facts || page.toc.length > 1"
            class="sticky top-4 flex flex-[1_1_300px] flex-col gap-5"
        >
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
        </aside>
    </div>
</template>
