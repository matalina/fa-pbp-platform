<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { Crumb } from '@/types/forums';

defineProps<{ crumbs: Crumb[]; current?: string }>();
</script>

<template>
    <nav aria-label="Breadcrumb" class="text-[13px] text-subtle">
        <ol class="m-0 flex list-none flex-wrap items-center gap-x-1.5 p-0">
            <li><Link href="/forums">Forums</Link></li>
            <li
                v-for="crumb in crumbs"
                :key="crumb.id"
                class="flex items-center gap-1.5"
            >
                <span aria-hidden="true">›</span>
                <Link :href="crumb.url">{{ crumb.name }}</Link>
            </li>
            <li v-if="current" class="flex items-center gap-1.5">
                <span aria-hidden="true">›</span>
                <span aria-current="page">{{ current }}</span>
            </li>
        </ol>
    </nav>
</template>
