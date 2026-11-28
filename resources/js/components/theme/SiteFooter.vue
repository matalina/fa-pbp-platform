<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage<{ site: { gameYear: number } }>();
const gameYear = computed(() => page.props.site.gameYear);

// The pages every visitor should be able to find: staff-edited site pages later.
const links = [
    { href: '/rules', label: 'Rules' },
    { href: '/terms', label: 'Terms of Service' },
    { href: '/privacy', label: 'Privacy' },
    { href: '/credits', label: 'Credits' },
];
</script>

<template>
    <footer class="border-t-2 border-brand bg-surface text-sm text-subtle">
        <div
            class="mx-auto flex max-w-[1240px] flex-wrap items-center justify-between gap-3 px-4 py-6 sm:px-6"
        >
            <p class="font-mono text-xs tracking-[0.12em] uppercase">
                The First Age · Moscow · {{ gameYear }}
            </p>
            <nav aria-label="Site information">
                <ul class="m-0 flex list-none flex-wrap gap-x-1 gap-y-1 p-0">
                    <li v-for="link in links" :key="link.href">
                        <Link
                            :href="link.href"
                            class="inline-flex min-h-11 items-center rounded px-2 font-semibold text-link underline-offset-4 hover:text-link-hover hover:underline"
                            >{{ link.label }}</Link
                        >
                    </li>
                </ul>
            </nav>
        </div>
    </footer>
</template>
