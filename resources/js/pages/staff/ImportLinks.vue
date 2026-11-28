<script setup lang="ts">
import PageHead from '@/components/PageHead.vue';
import type { ReviewCounts } from '@/components/staff/ReviewTabs.vue';
import ReviewTabs from '@/components/staff/ReviewTabs.vue';
import { useDates } from '@/composables/useDates';

defineProps<{
    review: ReviewCounts;
    links: {
        key: string;
        label: string;
        ranAt: string | null;
        patterns: { pattern: string; count: number; examples: number[] }[];
    }[];
    files: { url: string; error: string }[];
    filesTotal: number;
}>();

const { format } = useDates();

const sectionHeading =
    'm-0 font-display text-2xl font-semibold tracking-[0.12em] text-subtle uppercase';
</script>

<template>
    <PageHead title="Switch-day review: links and files" />

    <div class="flex flex-col gap-8">
        <ReviewTabs current="links" :review="review" />

        <section aria-labelledby="links-h" class="flex flex-col gap-4">
            <h2 id="links-h" :class="sectionHeading">Links not mapped</h2>
            <p class="m-0 max-w-[70ch] text-sm text-subtle">
                Old addresses the import didn’t recognise, grouped by shape
                (numbers shown as N). They stay as they were; fix a post by hand
                or leave it. Most are the forum before MyBB (ZetaBoards), which
                no longer exists.
            </p>

            <div
                v-for="group in links"
                :key="group.key"
                class="rounded border border-line bg-surface"
            >
                <h3
                    class="m-0 border-b border-line px-4 py-3 text-base font-semibold"
                >
                    {{ group.label }}
                    <span class="text-sm font-normal text-subtle">
                        ·
                        {{
                            group.ranAt
                                ? `imported ${format(group.ranAt)}`
                                : 'not imported yet'
                        }}</span
                    >
                </h3>
                <p
                    v-if="group.patterns.length === 0"
                    class="m-0 px-4 py-3 text-sm text-subtle"
                >
                    Every link was mapped.
                </p>
                <ul v-else class="m-0 list-none p-0">
                    <li
                        v-for="p in group.patterns"
                        :key="p.pattern"
                        class="flex flex-wrap items-baseline gap-x-3 gap-y-1 border-t border-line px-4 py-2 text-sm first:border-t-0"
                    >
                        <span class="font-mono text-xs break-all">{{
                            p.pattern
                        }}</span>
                        <span class="text-subtle">× {{ p.count }}</span>
                        <span
                            v-if="group.key === 'forums' && p.examples.length"
                            class="flex flex-wrap gap-2"
                        >
                            <a
                                v-for="pid in p.examples"
                                :key="pid"
                                :href="`/forums/p/${pid}`"
                                >post {{ pid }}</a
                            >
                        </span>
                    </li>
                </ul>
            </div>
        </section>

        <section aria-labelledby="files-h" class="flex flex-col gap-4">
            <h2 id="files-h" :class="sectionHeading">
                Files that couldn’t be fetched ({{ filesTotal }})
            </h2>
            <p class="m-0 max-w-[70ch] text-sm text-subtle">
                Images and attachments on other sites that were gone or
                unreachable. Posts keep their old address. Run the import with
                <code>--retry-failed</code> to try them again.
            </p>
            <p v-if="files.length === 0" class="m-0 text-sm">None.</p>
            <ul
                v-else
                class="m-0 list-none rounded border border-line bg-surface p-0"
            >
                <li
                    v-for="f in files"
                    :key="f.url"
                    class="flex flex-wrap items-baseline gap-x-3 border-t border-line px-4 py-2 text-sm first:border-t-0"
                >
                    <span class="font-mono text-xs break-all">{{ f.url }}</span>
                    <span class="text-subtle">{{ f.error }}</span>
                </li>
            </ul>
            <p v-if="filesTotal > files.length" class="m-0 text-sm text-subtle">
                Showing the first {{ files.length }}.
            </p>
        </section>
    </div>
</template>
