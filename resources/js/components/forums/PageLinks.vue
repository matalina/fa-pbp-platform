<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { Pagination } from '@/types/forums';

/**
 * Page 1 2 3 … links that keep the current path and query.
 */
const props = defineProps<{ pagination: Pagination; label?: string }>();

const page = usePage();

function href(n: number): string {
    const url = new URL(page.url, 'http://x');

    if (n === 1) {
        url.searchParams.delete('page');
    } else {
        url.searchParams.set('page', String(n));
    }

    return url.pathname + url.search;
}

const pages = computed(() => {
    const { current, last } = props.pagination;
    const wanted = new Set([
        1,
        last,
        current - 2,
        current - 1,
        current,
        current + 1,
        current + 2,
    ]);
    const list = [...wanted]
        .filter((n) => n >= 1 && n <= last)
        .sort((a, b) => a - b);
    const out: (number | null)[] = [];

    list.forEach((n, i) => {
        if (i > 0 && n - list[i - 1] > 1) {
            out.push(null);
        }

        out.push(n);
    });

    return out;
});
</script>

<template>
    <nav
        v-if="pagination.last > 1"
        :aria-label="label ?? 'Pages'"
        class="flex flex-wrap items-center gap-1 text-sm"
    >
        <span
            class="mr-2 font-mono text-xs tracking-[0.06em] text-link uppercase"
            >Page {{ pagination.current }} of {{ pagination.last }}</span
        >
        <template v-for="(n, i) in pages" :key="i">
            <span v-if="n === null" class="px-1 text-subtle" aria-hidden="true"
                >…</span
            >
            <span
                v-else-if="n === pagination.current"
                aria-current="page"
                class="flex min-h-10 min-w-10 items-center justify-center rounded bg-chip font-semibold"
                >{{ n }}</span
            >
            <Link
                v-else
                :href="href(n)"
                class="flex min-h-10 min-w-10 items-center justify-center rounded border border-line font-semibold no-underline"
                >{{ n }}</Link
            >
        </template>
    </nav>
</template>
