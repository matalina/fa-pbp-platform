<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

/**
 * The switch-day review's header and tabs: one place for staff to check
 * what the import matched, with how much is left on each tab.
 */
export type ReviewCounts = {
    logins: number;
    profiles: number;
    characters: number;
    links: number;
    files: number;
};

const props = defineProps<{
    current: 'profiles' | 'characters' | 'links';
    review: ReviewCounts;
}>();

const tabs = [
    {
        key: 'profiles',
        title: 'Logins and profiles',
        href: '/staff/import-review',
        left: props.review.logins + props.review.profiles,
    },
    {
        key: 'characters',
        title: 'Characters, wiki pages and past lives',
        href: '/staff/import-review/characters',
        left: props.review.characters,
    },
    {
        key: 'links',
        title: 'Links and files',
        href: '/staff/import-review/links',
        left: null,
    },
] as const;

const total =
    props.review.logins + props.review.profiles + props.review.characters;
</script>

<template>
    <div class="flex flex-col gap-4">
        <div>
            <p class="fa-kicker">Staff</p>
            <h1 class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]">
                Switch-day review
            </h1>
            <p class="mt-2 max-w-[70ch] text-subtle">
                What the import matched, for staff to confirm before the site
                opens: logins, characters and their bio threads, wiki pages and
                past lives, and what it couldn’t place. Re-running the import
                keeps your choices.
                <strong class="text-ink">{{
                    total === 0
                        ? 'Nothing is waiting.'
                        : `${total} ${total === 1 ? 'row is' : 'rows are'} waiting.`
                }}</strong>
            </p>
            <p class="mt-2 max-w-[70ch] text-sm text-subtle">
                When you’re done, apply your choices on the server:
                <code
                    >php artisan fa:upgrade --from=accounts
                    --skip-downloads</code
                >
            </p>
        </div>

        <nav aria-label="Switch-day review" class="flex flex-wrap gap-2">
            <Link
                v-for="tab in tabs"
                :key="tab.key"
                :href="tab.href"
                :aria-current="tab.key === current ? 'page' : undefined"
                class="inline-flex min-h-11 items-center gap-2 rounded border px-4 font-semibold"
                :class="
                    tab.key === current
                        ? 'border-link bg-surface text-ink'
                        : 'border-line text-subtle hover:text-ink'
                "
            >
                {{ tab.title }}
                <span
                    v-if="tab.left"
                    class="rounded bg-amber-bg px-2 text-xs text-amber-ink"
                    >{{ tab.left }}</span
                >
            </Link>
        </nav>
    </div>
</template>
