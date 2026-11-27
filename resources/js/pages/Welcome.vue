<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import PageHead from '@/components/PageHead.vue';
import { computed } from 'vue';
import AscendancyMark from '@/components/theme/AscendancyMark.vue';
import type { User } from '@/types';

const page = usePage<{
    auth: { user: User | null };
    site: { gameYear: number };
}>();
const signedIn = computed(() => page.props.auth.user !== null);

const gameYear = computed(() => page.props.site.gameYear);

const sections = computed(() => [
    {
        title: 'Setting',
        text: `Moscow, ${gameYear.value}, and the Ages before it.`,
    },
    { title: 'Get started', text: 'How to join and make a character.' },
    { title: 'Our game stories', text: 'Every thread of the story so far.' },
    {
        title: 'Community',
        text: 'Chat, Discord, the forums and how to reach staff.',
    },
]);
</script>

<template>
    <PageHead
        title="Home"
        description="A play-by-post role-play set in near-future Moscow: forums, a wiki and chat for The First Age."
    />

    <section
        class="flex flex-col gap-6 border-b-2 border-brand pb-8 sm:flex-row sm:items-center sm:gap-10"
    >
        <AscendancyMark :size="120" class="size-20 sm:size-[120px]" />
        <div class="flex flex-col gap-3">
            <p class="fa-kicker">IC date · {{ gameYear }} · Moscow</p>
            <h1
                class="font-display text-[44px] leading-[0.95] font-bold tracking-[0.03em] uppercase sm:text-[64px]"
            >
                The First Age
            </h1>
            <p class="max-w-[60ch] text-[17px] leading-relaxed">
                A play-by-post role-play in near-future Moscow. The new home for
                the forums, wiki and chat is being built here.
            </p>
            <div v-if="!signedIn" class="flex flex-wrap gap-3 pt-2">
                <Link
                    href="/register"
                    class="flex min-h-11 items-center rounded bg-action px-[22px] font-semibold text-white no-underline hover:text-white hover:brightness-90"
                    >Join</Link
                >
                <Link
                    href="/login"
                    class="flex min-h-11 items-center rounded border border-line bg-surface px-[22px] font-semibold text-ink no-underline hover:bg-chip hover:text-ink"
                    >Log in</Link
                >
            </div>
        </div>
    </section>

    <section aria-labelledby="sections-heading" class="pt-8">
        <h2
            id="sections-heading"
            class="mb-4 font-display text-xl font-semibold tracking-[0.14em] text-subtle uppercase"
        >
            Explore
        </h2>
        <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <li
                v-for="section in sections"
                :key="section.title"
                class="rounded border border-line bg-surface p-5"
            >
                <h3
                    class="font-display text-[22px] font-semibold tracking-[0.02em] uppercase"
                >
                    {{ section.title }}
                </h3>
                <p class="mt-1 text-sm text-subtle">{{ section.text }}</p>
                <p class="mt-3 font-mono text-xs text-subtle">Coming soon</p>
            </li>
        </ul>
    </section>
</template>
