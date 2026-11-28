<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import PageHead from '@/components/PageHead.vue';
import LinkItem from '@/components/staff/LinkItem.vue';
import type { LinkMatch } from '@/components/staff/LinkItem.vue';
import type { ReviewCounts } from '@/components/staff/ReviewTabs.vue';
import ReviewTabs from '@/components/staff/ReviewTabs.vue';

/**
 * Who goes with whom: each character with its bio thread, old wiki page
 * and past lives, and what's left over. Staff confirm or fix a link in a
 * click; re-runs of the import keep those choices.
 */
defineProps<{
    rows: {
        id: number;
        name: string;
        url: string;
        status: string;
        bioThread: { subject: string; url: string; status: string } | null;
        wikiPages: LinkMatch[];
        pastLives: LinkMatch[];
        hasBio: boolean;
        needsLook: boolean;
    }[];
    show: 'check' | 'all';
    leftover: { wikiPages: LinkMatch[]; pastLives: LinkMatch[] };
    counts: {
        wikiPages: Record<string, number>;
        pastLives: Record<string, number>;
    };
    characters: { id: number; name: string }[];
    canDecide: boolean;
    review: ReviewCounts;
}>();

function rerun(): void {
    router.post(
        '/staff/import-review/wiki-rerun',
        {},
        { preserveScroll: true },
    );
}

const heading =
    'm-0 font-display text-lg font-semibold tracking-[0.12em] text-subtle uppercase';
const summary = (c: Record<string, number>) =>
    ['auto', 'confirmed', 'suggested', 'unmatched', 'ignored']
        .filter((k) => c[k])
        .map((k) => `${c[k]} ${k === 'auto' ? 'automatic' : k}`)
        .join(' · ');
</script>

<template>
    <PageHead title="Switch-day review: characters" noindex />

    <div class="flex flex-col gap-6">
        <ReviewTabs current="characters" :review="review" />
        <div class="flex flex-col gap-2">
            <h2 class="m-0 text-xl font-semibold">Who goes with whom</h2>
            <p class="m-0 max-w-[760px] text-subtle">
                Each character with its bio thread, its old wiki page and its
                past lives. Confirm or change the suggested links. A confirmed
                past life links at once; a confirmed wiki page joins the
                character’s bio when the wiki import runs again.
            </p>
            <p class="m-0 text-[13px] text-subtle">
                Wiki pages: {{ summary(counts.wikiPages) || 'none yet' }}. Past
                lives: {{ summary(counts.pastLives) || 'none yet' }}.
            </p>
            <div class="flex flex-wrap items-center gap-2 pt-1">
                <Link
                    :href="`/staff/import-review/characters?show=${show === 'check' ? 'all' : 'check'}`"
                    class="flex min-h-10 items-center rounded border border-line px-3 text-sm font-semibold text-ink no-underline"
                    >{{
                        show === 'check'
                            ? 'Show every character'
                            : 'Show only those to check'
                    }}</Link
                >
                <button
                    v-if="canDecide"
                    type="button"
                    class="min-h-10 rounded bg-action px-3 text-sm font-semibold text-white"
                    @click="rerun"
                >
                    Run the wiki import again
                </button>
            </div>
        </div>

        <datalist id="character-names">
            <option v-for="c in characters" :key="c.id" :value="c.name" />
        </datalist>

        <p v-if="rows.length === 0" class="m-0 text-subtle">
            Nothing to check: every link is automatic or confirmed.
        </p>
        <ul v-else class="m-0 flex list-none flex-col gap-3 p-0">
            <li
                v-for="row in rows"
                :key="row.id"
                class="grid gap-3 rounded border border-line bg-surface p-4 md:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)_minmax(0,1.4fr)]"
            >
                <div class="flex flex-col gap-1">
                    <Link :href="row.url" class="text-lg font-semibold">{{
                        row.name
                    }}</Link>
                    <span class="text-[12px] text-subtle"
                        >{{ row.hasBio ? 'Has a bio page' : 'No bio page' }} ·
                        {{ row.status }}</span
                    >
                    <span class="text-[13px]">
                        Bio thread:
                        <a v-if="row.bioThread" :href="row.bioThread.url">{{
                            row.bioThread.subject
                        }}</a>
                        <span v-else class="text-subtle">none</span>
                    </span>
                </div>
                <div class="flex flex-col gap-2">
                    <h2 :class="heading">Wiki page</h2>
                    <ul class="m-0 flex list-none flex-col gap-2 p-0">
                        <LinkItem
                            v-for="item in row.wikiPages"
                            :key="item.id"
                            :item="item"
                            list-id="character-names"
                            :characters="characters"
                            :can-decide="canDecide"
                            :linked="true"
                        />
                    </ul>
                    <p
                        v-if="row.wikiPages.length === 0"
                        class="m-0 text-[13px] text-subtle"
                    >
                        None
                    </p>
                </div>
                <div class="flex flex-col gap-2">
                    <h2 :class="heading">Past lives</h2>
                    <ul class="m-0 flex list-none flex-col gap-2 p-0">
                        <LinkItem
                            v-for="item in row.pastLives"
                            :key="item.id"
                            :item="item"
                            list-id="character-names"
                            :characters="characters"
                            :can-decide="canDecide"
                            :linked="true"
                        />
                    </ul>
                    <p
                        v-if="row.pastLives.length === 0"
                        class="m-0 text-[13px] text-subtle"
                    >
                        None
                    </p>
                </div>
            </li>
        </ul>

        <section
            v-for="part in [
                { key: 'wikiPages', title: 'Wiki pages with no character' },
                { key: 'pastLives', title: 'Past lives with no character' },
            ] as const"
            :key="part.key"
            class="flex flex-col gap-3"
        >
            <h2 class="fa-heading m-0 text-[24px]">
                {{ part.title }} ({{ leftover[part.key].length }})
            </h2>
            <p class="m-0 text-[13px] text-subtle">
                They stay wiki pages. Choose a character only if one belongs to
                it; otherwise set it aside.
            </p>
            <ul
                v-if="leftover[part.key].length"
                class="m-0 grid list-none gap-3 rounded border border-line bg-surface p-4 sm:grid-cols-2"
            >
                <LinkItem
                    v-for="item in leftover[part.key]"
                    :key="item.id"
                    :item="item"
                    list-id="character-names"
                    :characters="characters"
                    :can-decide="canDecide"
                    :linked="false"
                />
            </ul>
        </section>
    </div>
</template>
