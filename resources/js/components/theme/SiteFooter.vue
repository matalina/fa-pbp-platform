<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage<{ site: { gameYear: number } }>();
const gameYear = computed(() => page.props.site.gameYear);
</script>

<template>
    <footer class="border-t-2 border-brand bg-surface text-sm text-subtle">
        <div
            class="mx-auto flex max-w-[1240px] flex-wrap items-center justify-between gap-3 px-4 py-6 sm:px-6"
        >
            <p class="font-mono text-xs tracking-[0.12em] uppercase">
                The First Age · Moscow · {{ gameYear }}
            </p>
            <nav aria-label="Footer">
                <ul class="flex flex-wrap gap-4">
                    <li><Link href="/credits">Credits</Link></li>
                </ul>
            </nav>
        </div>
    </footer>
</template>
